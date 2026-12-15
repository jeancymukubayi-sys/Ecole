<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/calc.php';
require_role('directeur');
$pdo = db();
$in = input();
$action = $_GET['action'] ?? ($in['action'] ?? '');

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/modules.php';
require_once __DIR__ . '/../includes/mailer.php';

switch ($action) {
    case 'stats':
        ok([
            'etudiants' => one('SELECT COUNT(*) FROM etudiants WHERE archive = 0'),
            'enseignants' => one('SELECT COUNT(*) FROM utilisateurs WHERE role = ?', ['enseignant']),
            'classes' => one('SELECT COUNT(*) FROM classes WHERE archive = 0'),
            'options' => one('SELECT COUNT(*) FROM options'),
            'cours' => one('SELECT COUNT(*) FROM cours'),
            'en_attente' => one('SELECT COUNT(*) FROM soumissions WHERE statut = ?', ['en_attente']),
            'valides' => one('SELECT COUNT(*) FROM soumissions WHERE statut = ?', ['valide']),
            'publies' => one('SELECT COUNT(*) FROM soumissions WHERE statut = ?', ['publie']),
            'inscriptions' => one('SELECT COUNT(*) FROM inscriptions WHERE statut = ?', ['en_attente']),
            'paiements_attente' => one('SELECT COUNT(*) FROM paiements WHERE statut = ?', ['en_attente']),
            'effectifs' => rows('SELECT c.nom AS classe, o.nom AS opt, COUNT(e.id) AS n FROM classes c JOIN options o ON o.id = c.option_id LEFT JOIN etudiants e ON e.classe_id = c.id AND e.archive = 0 WHERE c.archive = 0 GROUP BY c.id, o.nom ORDER BY c.nom'),
        ]);

    case 'ref':
        json_out(['ok' => true,
            'options' => rows('SELECT * FROM options ORDER BY nom'),
            'classes' => rows('SELECT c.id, c.nom, c.option_id, o.nom AS opt FROM classes c JOIN options o ON o.id = c.option_id WHERE c.archive = 0 ORDER BY c.nom'),
            'cours' => rows('SELECT * FROM cours ORDER BY nom'),
            'annees' => rows('SELECT * FROM annees_scolaires ORDER BY libelle DESC'),
            'seuil' => seuil(),
            'ecole' => ['nom' => param('ecole_nom', ''), 'province' => param('ecole_province', ''), 'ville' => param('ecole_ville', ''),
                        'commune' => param('ecole_commune', ''), 'code' => param('ecole_code', '')]]);

    // ---- Vérification, validation, publication ----
    case 'soumissions':
        $st = $_GET['statut'] ?? '';
        $sql = 'SELECT s.id, s.statut, s.transmis_le, s.valide_le, c.nom AS classe, co.nom AS cours, u.nom_complet AS enseignant FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id JOIN classes c ON c.id = cc.classe_id JOIN cours co ON co.id = cc.cours_id LEFT JOIN utilisateurs u ON u.id = s.enseignant_id';
        $p = [];
        if ($st !== '') { $sql .= ' WHERE s.statut = ?'; $p[] = $st; }
        ok(rows($sql . ' ORDER BY s.updated_at DESC', $p));

    case 'detail':
        $s = rows('SELECT s.*, cc.classe_id, cc.max_periode, cc.a_examen, co.nom AS cours, u.nom_complet AS enseignant FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id JOIN cours co ON co.id = cc.cours_id LEFT JOIN utilisateurs u ON u.id = s.enseignant_id WHERE s.id = ?', [(int)($_GET['id'] ?? 0)])[0] ?? fail('Introuvable', 404);
        $e = rows('SELECT e.matricule, e.nom, e.postnom, e.prenom, k.p1, k.p2, k.e1, k.p3, k.p4, k.e2 FROM etudiants e LEFT JOIN cotes k ON k.etudiant_id = e.id AND k.classe_cours_id = ? WHERE e.classe_id = ? AND e.archive = 0 ORDER BY e.nom', [$s['classe_cours_id'], $s['classe_id']]);
        json_out(['ok' => true, 'soumission' => $s, 'data' => $e]);

    case 'decider':
        $id = (int)($in['id'] ?? 0);
        $d = (string)($in['decision'] ?? '');
        $com = trim((string)($in['commentaire'] ?? ''));
        $row = rows('SELECT statut FROM soumissions WHERE id = ?', [$id])[0] ?? fail('Introuvable', 404);
        $map = ['valider' => ['en_attente', 'valide'], 'corriger' => ['en_attente', 'a_corriger'], 'rouvrir' => ['valide', 'a_corriger']];
        if (!isset($map[$d])) fail('Décision inconnue');
        [$from, $to] = $map[$d];
        if ($row['statut'] !== $from) fail('Statut actuel incompatible : ' . $row['statut'], 409);
        if ($to === 'a_corriger' && $com === '') fail('Un commentaire est obligatoire pour demander une correction.');
        $pdo->prepare('UPDATE soumissions SET statut = ?, commentaire = ?, valide_le = ? WHERE id = ?')
            ->execute([$to, $com !== '' ? $com : null, $to === 'valide' ? date('Y-m-d H:i:s') : null, $id]);
        log_action($d, 'soumission', $id, $com);
        ok();

    case 'publier':
        $cl = (int)($in['classe_id'] ?? 0);
        $tot = one('SELECT COUNT(*) FROM classe_cours WHERE classe_id = ?', [$cl]);
        $val = one('SELECT COUNT(*) FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id WHERE cc.classe_id = ? AND s.statut IN (?,?)', [$cl, 'valide', 'publie']);
        if ($tot === 0) fail('Cette classe n’a aucun cours : ajoutez-en dans « Classes et cours ».');
        if ($val < $tot) {
            $manq = array_column(rows('SELECT co.nom FROM classe_cours cc JOIN cours co ON co.id = cc.cours_id LEFT JOIN soumissions s ON s.classe_cours_id = cc.id WHERE cc.classe_id = ? AND (s.id IS NULL OR s.statut NOT IN (?,?)) ORDER BY cc.ordre LIMIT 6', [$cl, 'valide', 'publie']), 'nom');
            fail('Publication impossible : ' . $val . ' cours validés sur ' . $tot . '. Manquants : ' . implode(', ', $manq) . ($tot - $val > 6 ? '…' : '') . '.');
        }
        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare('INSERT INTO resultats(etudiant_id, total, maximum, moyenne, pourcentage, decision, publie, date_publication) VALUES(?,?,?,?,?,?,1,NOW()) ON DUPLICATE KEY UPDATE total=VALUES(total), maximum=VALUES(maximum), moyenne=VALUES(moyenne), pourcentage=VALUES(pourcentage), decision=VALUES(decision), publie=1, date_publication=NOW()');
            foreach (rows('SELECT id FROM etudiants WHERE classe_id = ? AND archive = 0', [$cl]) as $e) {
                $r = bulletin((int)$e['id'])['resume'];
                $ins->execute([$e['id'], $r['total'], $r['maximum'], $r['moyenne'], $r['pourcentage'], $r['decision']]);
            }
            $pdo->prepare('UPDATE soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id SET s.statut = ?, s.publie_le = NOW() WHERE cc.classe_id = ? AND s.statut = ?')->execute(['publie', $cl, 'valide']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fail('Échec de la publication');
        }
        log_action('publication', 'classe', $cl);
        ok();

    case 'historique':
        $sql = 'SELECT h.created_at, h.action, h.entite, h.entite_id, h.details, u.username FROM historique h LEFT JOIN utilisateurs u ON u.id = h.utilisateur_id';
        $p = [];
        if (($_GET['filtre'] ?? '') === 'publications') { $sql .= ' WHERE h.action = ?'; $p[] = 'publication'; }
        ok(rows($sql . ' ORDER BY h.id DESC LIMIT 200', $p));

    // ---- Étudiants ----
    case 'etudiants':
        $q = '%' . trim((string)($_GET['q'] ?? '')) . '%';
        ok(rows('SELECT e.*, c.nom AS classe, o.nom AS opt FROM etudiants e JOIN classes c ON c.id = e.classe_id JOIN options o ON o.id = c.option_id WHERE e.archive = 0 AND (e.matricule LIKE ? OR e.nom LIKE ? OR e.postnom LIKE ? OR e.prenom LIKE ?) ORDER BY e.nom, e.postnom LIMIT 300', [$q, $q, $q, $q]));

    case 'etudiant_save':
        $id = (int)($in['id'] ?? 0);
        $sexe = (string)($in['sexe'] ?? '');
        if (!in_array($sexe, ['M', 'F'], true)) fail('Sexe invalide');
        $classe = (int)($in['classe_id'] ?? 0);
        if (!one('SELECT COUNT(*) FROM classes WHERE id = ?', [$classe])) fail('Classe invalide');
        $mat = trim((string)($in['matricule'] ?? ''));
        $data = [txt('nom'), txt('postnom', false), txt('prenom', false), $sexe, txt('date_naissance', false), txt('lieu_naissance', false), txt('adresse', false), txt('telephone', false), $classe];
        try {
            if ($id) {
                $pdo->prepare('UPDATE etudiants SET nom=?, postnom=?, prenom=?, sexe=?, date_naissance=?, lieu_naissance=?, adresse=?, telephone=?, classe_id=? WHERE id=?')->execute([...$data, $id]);
                if ($mat !== '') $pdo->prepare('UPDATE etudiants SET matricule=? WHERE id=?')->execute([$mat, $id]);
            } else {
                if ($mat === '') $mat = date('Y') . '-' . str_pad((string)one('SELECT COALESCE(MAX(id),0)+1 FROM etudiants'), 5, '0', STR_PAD_LEFT);
                $pdo->prepare('INSERT INTO etudiants(nom, postnom, prenom, sexe, date_naissance, lieu_naissance, adresse, telephone, classe_id, matricule) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([...$data, $mat]);
                $id = (int)$pdo->lastInsertId();
            }
        } catch (PDOException $e) {
            fail($e->getCode() === '23000' ? 'Ce matricule existe déjà.' : 'Erreur de base de données');
        }
        log_action('etudiant_save', 'etudiant', $id);
        ok(['id' => $id, 'matricule' => $mat]);

    case 'etudiant_archive':
        $pdo->prepare('UPDATE etudiants SET archive = 1 WHERE id = ?')->execute([(int)($in['id'] ?? 0)]);
        log_action('archivage', 'etudiant', (int)($in['id'] ?? 0));
        ok();

    // ---- Enseignants ----
    case 'enseignants':
        json_out(['ok' => true,
            'data' => rows('SELECT id, username, nom_complet, sexe, telephone, adresse, actif FROM utilisateurs WHERE role = ? ORDER BY nom_complet', ['enseignant']),
            'attributions' => rows('SELECT a.id, u.nom_complet AS enseignant, c.nom AS classe, co.nom AS cours FROM attributions a JOIN utilisateurs u ON u.id = a.enseignant_id JOIN classes c ON c.id = a.classe_id JOIN cours co ON co.id = a.cours_id ORDER BY u.nom_complet, c.nom')]);

    case 'enseignant_save':
        $id = (int)($in['id'] ?? 0);
        $pw = (string)($in['password'] ?? '');
        if (!$id && strlen($pw) < 8) fail('Mot de passe : 8 caractères minimum');
        $sexe = (string)($in['sexe'] ?? '') ?: null;
        try {
            if ($id) {
                $pdo->prepare('UPDATE utilisateurs SET nom_complet=?, sexe=?, telephone=?, adresse=? WHERE id=? AND role=?')->execute([txt('nom_complet'), $sexe, txt('telephone', false), txt('adresse', false), $id, 'enseignant']);
                if ($pw !== '') $pdo->prepare('UPDATE utilisateurs SET password_hash=? WHERE id=? AND role=?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id, 'enseignant']);
            } else {
                $pdo->prepare('INSERT INTO utilisateurs(username, password_hash, nom_complet, role, sexe, telephone, adresse) VALUES(?,?,?,?,?,?,?)')->execute([txt('username'), password_hash($pw, PASSWORD_DEFAULT), txt('nom_complet'), 'enseignant', $sexe, txt('telephone', false), txt('adresse', false)]);
                $id = (int)$pdo->lastInsertId();
            }
        } catch (PDOException $e) {
            fail('Nom d’utilisateur déjà utilisé ou données invalides');
        }
        log_action('enseignant_save', 'utilisateur', $id);
        ok();

    case 'enseignant_toggle':
        $pdo->prepare('UPDATE utilisateurs SET actif = 1 - actif WHERE id = ? AND role = ?')->execute([(int)($in['id'] ?? 0), 'enseignant']);
        log_action('enseignant_toggle', 'utilisateur', (int)($in['id'] ?? 0));
        ok();

    case 'attribuer':
        $c = (int)($in['classe_id'] ?? 0);
        $co = (int)($in['cours_id'] ?? 0);
        if (!one('SELECT COUNT(*) FROM classe_cours WHERE classe_id = ? AND cours_id = ?', [$c, $co])) fail('Ce cours ne fait pas partie du programme de cette classe.');
        $pdo->prepare('INSERT IGNORE INTO attributions(enseignant_id, classe_id, cours_id) VALUES(?,?,?)')->execute([(int)($in['enseignant_id'] ?? 0), $c, $co]);
        log_action('attribution', 'classe', $c);
        ok();

    case 'attribution_delete':
        $pdo->prepare('DELETE FROM attributions WHERE id = ?')->execute([(int)($in['id'] ?? 0)]);
        ok();

    // ---- Options, classes, cours ----
    case 'option_save':
        $id = (int)($in['id'] ?? 0);
        try {
            if ($id) {
                $pdo->prepare('UPDATE options SET nom=?, section=? WHERE id=?')->execute([txt('nom'), txt('section', false), $id]);
            } else {
                $pdo->prepare('INSERT INTO options(nom, section) VALUES(?,?)')->execute([txt('nom'), txt('section', false)]);
                $id = (int)$pdo->lastInsertId();
            }
        } catch (PDOException $e) { fail('Cette option existe déjà ou est invalide'); }
        log_action('option_save', 'option', $id);
        ok();

    case 'option_delete':
        $id = (int)($in['id'] ?? 0);
        if (one('SELECT COUNT(*) FROM inscriptions WHERE option_id = ?', [$id])) fail('Impossible : des inscriptions utilisent cette option.');
        if (one('SELECT COUNT(*) FROM classes WHERE option_id = ?', [$id])) fail('Impossible : des classes utilisent cette option. Modifiez ou supprimez-les d’abord.');
        $pdo->prepare('DELETE FROM options WHERE id = ?')->execute([$id]);
        log_action('option_delete', 'option', $id);
        ok();

    case 'classes_admin':
        ok(rows('SELECT c.id, c.nom, c.option_id, c.annee_id, o.nom AS opt, a.libelle AS annee, (SELECT COUNT(*) FROM etudiants e WHERE e.classe_id = c.id AND e.archive = 0) AS n FROM classes c JOIN options o ON o.id = c.option_id JOIN annees_scolaires a ON a.id = c.annee_id WHERE c.archive = 0 ORDER BY c.nom'));

    case 'classe_save':
        $id = (int)($in['id'] ?? 0);
        try {
            if ($id) {
                $pdo->prepare('UPDATE classes SET nom=?, option_id=?, annee_id=? WHERE id=?')->execute([txt('nom'), (int)($in['option_id'] ?? 0), (int)($in['annee_id'] ?? 0), $id]);
            } else {
                $pdo->prepare('INSERT INTO classes(nom, option_id, annee_id) VALUES(?,?,?)')->execute([txt('nom'), (int)($in['option_id'] ?? 0), (int)($in['annee_id'] ?? 0)]);
                $id = (int)$pdo->lastInsertId();
            }
        } catch (PDOException $e) { fail('Classe déjà existante ou invalide'); }
        log_action('classe_save', 'classe', $id);
        ok();

    case 'classe_delete':
        $id = (int)($in['id'] ?? 0);
        $n = one('SELECT COUNT(*) FROM etudiants WHERE classe_id = ?', [$id]);
        if ($n) fail('Impossible : cette classe contient ' . $n . ' étudiant(s) (archivés inclus). Changez-les de classe d’abord.');
        if (one('SELECT COUNT(*) FROM inscriptions WHERE classe_id = ?', [$id])) fail('Impossible : des inscriptions utilisent cette classe.');
        if (exam_actif() && one('SELECT COUNT(*) FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id WHERE cc.classe_id = ?', [$id])) fail('Impossible : des examens existent pour cette classe.');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE s FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id WHERE cc.classe_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM attributions WHERE classe_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM classe_cours WHERE classe_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM classes WHERE id = ?')->execute([$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fail('Suppression impossible');
        }
        log_action('classe_delete', 'classe', $id);
        ok();

    case 'cc_list':
        ok(rows('SELECT cc.id, co.nom AS cours, cc.max_periode, cc.a_examen, cc.ordre FROM classe_cours cc JOIN cours co ON co.id = cc.cours_id WHERE cc.classe_id = ? ORDER BY cc.ordre', [(int)($_GET['classe_id'] ?? 0)]));

    case 'cc_save':
        $nom = txt('cours_nom');
        $mp = (float)($in['max_periode'] ?? 0);
        if ($mp <= 0) fail('Maximum invalide');
        $pdo->prepare('INSERT IGNORE INTO cours(nom) VALUES(?)')->execute([$nom]);
        $coursId = one('SELECT id FROM cours WHERE nom = ?', [$nom]);
        $pdo->prepare('INSERT INTO classe_cours(classe_id, cours_id, max_periode, a_examen, ordre) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE max_periode=VALUES(max_periode), a_examen=VALUES(a_examen), ordre=VALUES(ordre)')
            ->execute([(int)($in['classe_id'] ?? 0), $coursId, $mp, !empty($in['a_examen']) ? 1 : 0, (int)($in['ordre'] ?? 0)]);
        log_action('cours_save', 'cours', $coursId);
        ok();

    case 'cc_delete':
        $id = (int)($in['id'] ?? 0);
        if (one('SELECT COUNT(*) FROM cotes WHERE classe_cours_id = ?', [$id])) fail('Des cotes existent déjà pour ce cours.');
        if (exam_actif() && one('SELECT COUNT(*) FROM examens WHERE classe_cours_id = ?', [$id])) fail('Des examens existent déjà pour ce cours.');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM soumissions WHERE classe_cours_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM classe_cours WHERE id = ?')->execute([$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            fail('Suppression impossible');
        }
        log_action('cours_delete', 'classe_cours', $id);
        ok();

    // ---- Inscriptions ----
    case 'insc_params':
        $st = insc_state();
        $st['attente'] = one('SELECT COUNT(*) FROM inscriptions WHERE statut = ?', ['en_attente']);
        ok($st);

    case 'insc_param_save':
        $deb = trim((string)($in['debut'] ?? ''));
        $fin = trim((string)($in['fin'] ?? ''));
        $max = (int)($in['max'] ?? 0);
        if (!date_ok($deb) || !date_ok($fin)) fail('Date invalide.');
        if ($deb !== '' && $fin !== '' && $fin < $deb) fail('La date de fin doit être après la date de début.');
        if ($max < 0) fail('Nombre maximum invalide.');
        set_param('inscription_debut', $deb);
        set_param('inscription_fin', $fin);
        set_param('inscription_max', (string)$max);
        log_action('inscription_param', 'parametre', null, $deb . ' → ' . $fin . ' / max ' . $max);
        ok();

    case 'insc_classes':
        $out = [];
        foreach (rows('SELECT c.id, c.nom, o.nom AS opt FROM classes c JOIN options o ON o.id = c.option_id WHERE c.archive = 0 ORDER BY c.nom') as $c) {
            $cfg = insc_class_cfg((int)$c['id']);
            $e = insc_state_classe((int)$c['id']);
            $out[] = $c + ['debut' => $cfg['debut'], 'fin' => $cfg['fin'], 'max' => $cfg['max'], 'total' => $e['total'], 'ouverte' => $e['ouverte'], 'raison' => $e['raison']];
        }
        ok($out);

    case 'insc_classe_save':
        $deb = trim((string)($in['debut'] ?? ''));
        $fin = trim((string)($in['fin'] ?? ''));
        $max = (int)($in['max'] ?? 0);
        if (!date_ok($deb) || !date_ok($fin)) fail('Date invalide.');
        if ($deb !== '' && $fin !== '' && $fin < $deb) fail('La date de fin doit être après la date de début.');
        if ($max < 0) fail('Nombre de places invalide.');
        $ids = !empty($in['all']) ? array_map('intval', array_column(rows('SELECT id FROM classes WHERE archive = 0'), 'id')) : [(int)($in['classe_id'] ?? 0)];
        foreach ($ids as $cid) {
            if (!one('SELECT COUNT(*) FROM classes WHERE id = ?', [$cid])) fail('Classe introuvable.');
            set_param('insc_' . $cid . '_debut', $deb);
            set_param('insc_' . $cid . '_fin', $fin);
            set_param('insc_' . $cid . '_max', (string)$max);
        }
        log_action('inscription_classe', 'classe', count($ids) === 1 ? $ids[0] : null, $deb . ' → ' . $fin . ' / ' . $max . ' places');
        ok();

    case 'insc_list':
        $st = (string)($_GET['statut'] ?? '');
        $q = '%' . trim((string)($_GET['q'] ?? '')) . '%';
        $sql = 'SELECT i.id, i.nom, i.postnom, i.prenom, i.sexe, i.telephone, i.email, i.statut, i.matricule, i.created_at, c.nom AS classe, o.nom AS opt, (SELECT em.statut FROM emails em WHERE em.inscription_id = i.id ORDER BY em.id DESC LIMIT 1) AS mail FROM inscriptions i JOIN classes c ON c.id = i.classe_id JOIN options o ON o.id = i.option_id WHERE (i.nom LIKE ? OR i.postnom LIKE ? OR i.prenom LIKE ? OR i.telephone LIKE ? OR i.matricule LIKE ?)';
        $p = [$q, $q, $q, $q, $q];
        if ($st !== '') { $sql .= ' AND i.statut = ?'; $p[] = $st; }
        ok(rows($sql . ' ORDER BY i.id DESC LIMIT 500', $p));

    case 'insc_detail':
        $i = rows('SELECT i.*, c.nom AS classe, o.nom AS opt FROM inscriptions i JOIN classes c ON c.id = i.classe_id JOIN options o ON o.id = i.option_id WHERE i.id = ?', [(int)($_GET['id'] ?? 0)])[0] ?? fail('Introuvable', 404);
        $em = rows('SELECT statut, erreur, created_at FROM emails WHERE inscription_id = ? ORDER BY id DESC LIMIT 1', [(int)$i['id']])[0] ?? null;
        $i['mail'] = $em['statut'] ?? null;
        $i['mail_err'] = $em['erreur'] ?? null;
        $i['mail_date'] = $em['created_at'] ?? null;
        if ($i['statut'] !== 'en_attente') {
            [$sub, $msg] = mail_inscription($i, $i['statut'] === 'admis' ? 'admis' : 'rejete', (string)($i['matricule'] ?? ''), (string)($i['motif_rejet'] ?? ''));
            $i['msg'] = $sub . "\n\n" . $msg;
            $i['wa'] = wa_number((string)$i['telephone']);
        }
        ok($i);

    case 'insc_decider':
        $id = (int)($in['id'] ?? 0);
        $dec = (string)($in['decision'] ?? '');
        $mat = trim((string)($in['matricule'] ?? ''));
        $motif = trim((string)($in['motif'] ?? ''));
        $i = rows('SELECT i.*, c.nom AS classe FROM inscriptions i JOIN classes c ON c.id = i.classe_id WHERE i.id = ?', [$id])[0] ?? fail('Introuvable', 404);
        if ($i['statut'] !== 'en_attente') fail('Cette inscription a déjà été traitée.', 409);
        if ($dec === 'admettre') {
            $pdo->beginTransaction();
            try {
                if ($mat === '') $mat = date('Y') . '-' . str_pad((string)one('SELECT COALESCE(MAX(id),0)+1 FROM etudiants'), 5, '0', STR_PAD_LEFT);
                $pdo->prepare('INSERT INTO etudiants(nom, postnom, prenom, sexe, lieu_naissance, telephone, classe_id, matricule) VALUES(?,?,?,?,?,?,?,?)')
                    ->execute([$i['nom'], $i['postnom'], $i['prenom'], $i['sexe'], $i['ville_natale'], $i['telephone'], $i['classe_id'], $mat]);
                $eid = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE inscriptions SET statut = ?, matricule = ?, etudiant_id = ?, decide_le = NOW(), decide_par = ? WHERE id = ?')
                    ->execute(['admis', $mat, $eid, $_SESSION['uid'], $id]);
                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                fail($e->getCode() === '23000' ? 'Ce matricule existe déjà.' : 'Erreur de base de données');
            }
            log_action('inscription_admise', 'inscription', $id, $mat);
            respond_and_continue(['matricule' => $mat, 'en_cours' => true]);   // le Directeur n'attend pas l'envoi
            [$sub, $msg] = mail_inscription($i, 'admis', $mat);
            send_mail($i['email'], $sub, $msg, $id);
            exit;
        }
        if ($dec === 'rejeter') {
            $pdo->prepare('UPDATE inscriptions SET statut = ?, motif_rejet = ?, decide_le = NOW(), decide_par = ? WHERE id = ?')
                ->execute(['rejete', $motif !== '' ? $motif : null, $_SESSION['uid'], $id]);
            log_action('inscription_rejetee', 'inscription', $id, $motif);
            respond_and_continue(['en_cours' => true]);
            [$sub, $msg] = mail_inscription($i, 'rejete', '', $motif);
            send_mail($i['email'], $sub, $msg, $id);
            exit;
        }
        fail('Décision inconnue');

    case 'insc_mail_tous':
        $liste = rows('SELECT i.*, c.nom AS classe, (SELECT em.statut FROM emails em WHERE em.inscription_id = i.id AND em.sujet NOT LIKE ? ORDER BY em.id DESC LIMIT 1) AS mail FROM inscriptions i JOIN classes c ON c.id = i.classe_id WHERE i.statut <> ?', ['Inscription reçue%', 'en_attente']);
        $todo = array_values(array_filter($liste, fn($r) => $r['mail'] !== 'envoye'));
        respond_and_continue(['n' => count($todo)], 600);
        foreach ($todo as $i) {
            [$sub, $msg] = mail_inscription($i, $i['statut'] === 'admis' ? 'admis' : 'rejete', (string)($i['matricule'] ?? ''), (string)($i['motif_rejet'] ?? ''));
            send_mail($i['email'], $sub, $msg, (int)$i['id']);
        }
        exit;

    case 'insc_mail':
        $id = (int)($in['id'] ?? 0);
        $i = rows('SELECT i.*, c.nom AS classe FROM inscriptions i JOIN classes c ON c.id = i.classe_id WHERE i.id = ?', [$id])[0] ?? fail('Introuvable', 404);
        if ($i['statut'] === 'en_attente') fail('Décidez d’abord : admettre ou rejeter.');
        [$sub, $msg] = mail_inscription($i, $i['statut'] === 'admis' ? 'admis' : 'rejete', (string)($i['matricule'] ?? ''), (string)($i['motif_rejet'] ?? ''));
        [$sent, $err] = send_mail($i['email'], $sub, $msg, $id);
        ok(['email' => $sent, 'erreur' => $err]);

    // ---- Paiements et rapport de consultation ----
    case 'paiements':
        $st = (string)($_GET['statut'] ?? '');
        $sql = 'SELECT p.id, p.operateur, p.telephone_payeur, p.reference, p.montant, p.statut, p.created_at, e.matricule, e.nom, e.postnom, e.prenom, c.nom AS classe FROM paiements p JOIN etudiants e ON e.id = p.etudiant_id JOIN classes c ON c.id = e.classe_id';
        $p = [];
        if ($st !== '') { $sql .= ' WHERE p.statut = ?'; $p[] = $st; }
        json_out(['ok' => true, 'data' => rows($sql . ' ORDER BY p.id DESC LIMIT 500', $p),
                  'total' => one('SELECT COALESCE(SUM(montant),0) FROM paiements WHERE statut = ?', ['confirme']),
                  'params' => paiement_info()]);

    case 'paiement_decider':
        $id = (int)($in['id'] ?? 0);
        $dec = (string)($in['decision'] ?? '');
        $row = rows('SELECT statut FROM paiements WHERE id = ?', [$id])[0] ?? fail('Introuvable', 404);
        if ($dec === 'confirmer' && in_array($row['statut'], ['en_attente', 'rejete'], true)) {
            $pdo->prepare('UPDATE paiements SET statut = ?, confirme_le = NOW(), confirme_par = ? WHERE id = ?')->execute(['confirme', $_SESSION['uid'], $id]);
        } elseif ($dec === 'rejeter' && in_array($row['statut'], ['en_attente', 'confirme'], true)) {
            $pdo->prepare('UPDATE paiements SET statut = ?, confirme_le = NULL, confirme_par = ? WHERE id = ?')->execute(['rejete', $_SESSION['uid'], $id]);
        } else {
            fail('Action impossible pour ce paiement.', 409);
        }
        log_action('paiement_' . $dec, 'paiement', $id);
        ok();

    case 'paiement_param_save':
        $montant = (int)($in['montant'] ?? 0);
        if ($montant <= 0) fail('Montant invalide.');
        $mode = (string)($in['mode'] ?? '');
        if (!in_array($mode, ['manuel', 'auto'], true)) fail('Mode invalide.');
        $actif = ((string)($in['actif'] ?? '1')) === '0' ? '0' : '1';
        foreach (['num_orange', 'num_africell'] as $k) {
            $num = preg_replace('/[^0-9+]/', '', (string)($in[$k] ?? ''));
            if (strlen($num) < 9 || strlen($num) > 15) fail('Numéro invalide : ' . $k);
            set_param($k, $num);
        }
        set_param('paiement_montant', (string)$montant);
        set_param('paiement_mode', $mode);
        set_param('paiement_actif', $actif);
        log_action('paiement_param', 'parametre', null, $mode . ' / ' . $montant);
        ok();

    case 'rapport':
        $all = rapport_rows((int)($_GET['classe_id'] ?? 0));
        $exige = paiement_actif();
        $stats = [
            'publies' => count($all),
            'payes' => count(array_filter($all, fn($r) => $r['paye'])),
            'consultes' => count(array_filter($all, fn($r) => $r['consulte'])),
            'non_consultes' => count(array_filter($all, fn($r) => !$r['consulte'])),
            'non_payes' => $exige ? count(array_filter($all, fn($r) => !$r['paye'])) : 0,
            'paiement_actif' => $exige,
        ];
        json_out(['ok' => true, 'stats' => $stats, 'data' => rapport_filtrer($all, (string)($_GET['filtre'] ?? ''))]);

    case 'ecole_save':
        foreach (['nom' => 'ecole_nom', 'province' => 'ecole_province', 'ville' => 'ecole_ville', 'commune' => 'ecole_commune', 'code' => 'ecole_code'] as $champ => $cle) {
            $v = trim((string)($in[$champ] ?? ''));
            if (strlen($v) > 120) fail('Texte trop long : ' . $champ);
            if ($champ === 'code' && strlen($v) > 12) fail('Le code de l’école ne doit pas dépasser 12 caractères.');
            if ($champ === 'nom' && $v === '') fail('Le nom de l’école est obligatoire.');
            set_param($cle, $v);
        }
        log_action('ecole_save', 'parametre');
        ok();

    // ---- Publication par classe ----
    case 'publication_etat':
        ok(rows('SELECT c.id, c.nom, o.nom AS opt,
            (SELECT COUNT(*) FROM classe_cours cc WHERE cc.classe_id = c.id) AS nb_cours,
            (SELECT COUNT(*) FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id WHERE cc.classe_id = c.id AND s.statut = ?) AS valides,
            (SELECT COUNT(*) FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id WHERE cc.classe_id = c.id AND s.statut = ?) AS publies,
            (SELECT COUNT(*) FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id WHERE cc.classe_id = c.id AND s.statut = ?) AS attente,
            (SELECT COUNT(*) FROM etudiants e WHERE e.classe_id = c.id AND e.archive = 0) AS eleves,
            (SELECT COUNT(*) FROM resultats r JOIN etudiants e ON e.id = r.etudiant_id WHERE e.classe_id = c.id AND e.archive = 0 AND r.publie = 1) AS res_publies
            FROM classes c JOIN options o ON o.id = c.option_id WHERE c.archive = 0 ORDER BY c.nom', ['valide', 'publie', 'en_attente']));

    case 'publication_detail':
        ok(rows('SELECT co.nom AS cours, COALESCE(s.statut, ?) AS statut,
            (SELECT GROUP_CONCAT(u.nom_complet) FROM attributions a JOIN utilisateurs u ON u.id = a.enseignant_id WHERE a.classe_id = cc.classe_id AND a.cours_id = cc.cours_id) AS enseignants
            FROM classe_cours cc JOIN cours co ON co.id = cc.cours_id LEFT JOIN soumissions s ON s.classe_cours_id = cc.id
            WHERE cc.classe_id = ? ORDER BY cc.ordre', ['aucune', (int)($_GET['classe_id'] ?? 0)]));

    case 'depublier':
        $cl = (int)($in['classe_id'] ?? 0);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE resultats r JOIN etudiants e ON e.id = r.etudiant_id SET r.publie = 0 WHERE e.classe_id = ?')->execute([$cl]);
            $pdo->prepare('UPDATE soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id SET s.statut = ?, s.publie_le = NULL WHERE cc.classe_id = ? AND s.statut = ?')->execute(['valide', $cl, 'publie']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fail('Retrait de la publication impossible');
        }
        log_action('depublication', 'classe', $cl);
        ok();

    case 'valider_attente':
        $cl = (int)($in['classe_id'] ?? 0);
        $st = $pdo->prepare('UPDATE soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id SET s.statut = ?, s.valide_le = NOW() WHERE cc.classe_id = ? AND s.statut = ?');
        $st->execute(['valide', $cl, 'en_attente']);
        log_action('valider_tout', 'classe', $cl, $st->rowCount() . ' cours');
        ok(['n' => $st->rowCount()]);

    // ---- Mots de passe ----
    case 'enseignant_password':
        $pw = (string)($in['password'] ?? '');
        if (strlen($pw) < 8) fail('Mot de passe : 8 caractères minimum');
        $pdo->prepare('UPDATE utilisateurs SET password_hash = ? WHERE id = ? AND role = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), (int)($in['id'] ?? 0), 'enseignant']);
        log_action('enseignant_password', 'utilisateur', (int)($in['id'] ?? 0));
        ok();

    // ---- Reglages e-mail ----
    case 'mail_params':
        $c = mail_cfg();
        ok(['host' => $c['host'], 'port' => $c['port'], 'secure' => $c['secure'] === '' ? 'none' : $c['secure'], 'user' => $c['user'],
            'pass_set' => $c['pass'] !== '', 'from' => $c['from'], 'from_name' => $c['from_name'],
            'verify' => $c['verify'] ? '1' : '0', 'configured' => $c['host'] !== '', 'url' => param('url_publique', '')]);

    case 'mail_param_save':
        $host = trim((string)($in['host'] ?? ''));
        $port = (int)($in['port'] ?? 0);
        $secure = (string)($in['secure'] ?? 'ssl');
        $from = trim((string)($in['from'] ?? ''));
        if (!in_array($secure, ['ssl', 'tls', 'none'], true)) fail('Sécurité invalide.');
        if ($host !== '' && ($port < 1 || $port > 65535)) fail('Port invalide.');
        if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) fail('Adresse d’expédition invalide.');
        set_param('smtp_host', $host);
        set_param('smtp_port', (string)$port);
        set_param('smtp_secure', $secure);
        set_param('smtp_user', trim((string)($in['user'] ?? '')));
        set_param('smtp_from', $from);
        set_param('smtp_from_name', trim((string)($in['from_name'] ?? '')));
        $url = rtrim(trim((string)($in['url'] ?? '')), '/');
        if ($url !== '' && !preg_match('#^https?://[^ ]+$#', $url)) fail('Adresse publique invalide (ex. https://www.monecole.cd/ecole).');
        set_param('url_publique', $url);
        set_param('smtp_verify', ((string)($in['verify'] ?? '1')) === '0' ? '0' : '1');
        if ((string)($in['pass'] ?? '') !== '') set_param('smtp_pass', (string)$in['pass']);
        log_action('mail_param', 'parametre');
        ok();

    case 'mail_test':
        $to = trim((string)($in['to'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) fail('Adresse e-mail invalide.');
        [$sent, $err] = send_mail($to, 'Test d’envoi – ' . mail_cfg()['from_name'],
            "Bonjour,\n\nCeci est un e-mail de test envoyé depuis l’application de gestion scolaire.\nSi vous le lisez, l’envoi des e-mails fonctionne.\n\nCordialement.");
        ok(['email' => $sent, 'erreur' => $err]);

    case 'emails_log':
        ok(rows('SELECT created_at, destinataire, sujet, statut, erreur FROM emails ORDER BY id DESC LIMIT 40'));

    case 'historique_vider':
        $jours = (int)($in['jours'] ?? 0);
        if ($jours > 0) {
            $st = $pdo->prepare('DELETE FROM historique WHERE entite NOT IN (?,?) AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)');
            $st->execute(['examen', 'etudiant', $jours]);
        } else {
            $st = $pdo->prepare('DELETE FROM historique WHERE entite NOT IN (?,?)');   // la traçabilité des examens n'est jamais effacée
            $st->execute(['examen', 'etudiant']);
        }
        $n = $st->rowCount();
        log_action('historique_vide', 'historique', null, $n . ' ligne(s) supprimée(s)' . ($jours > 0 ? ' (plus de ' . $jours . ' jours)' : ''));
        ok(['n' => $n]);

    case 'seuil_save':
        $v = (float)($in['seuil'] ?? -1);
        if ($v < 0 || $v > 100) fail('Seuil invalide (0 à 100)');
        $pdo->prepare('UPDATE parametres SET valeur = ? WHERE cle = ?')->execute([(string)$v, 'seuil_validation']);
        log_action('seuil', 'parametre', null, (string)$v);
        ok();
}
fail('Action inconnue');
