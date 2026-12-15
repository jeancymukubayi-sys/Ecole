<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('directeur');
require_once __DIR__ . '/../includes/examens.php';
$pdo = db();
$in = input();
$action = $_GET['action'] ?? ($in['action'] ?? '');

function exam_dir(int $id): array {
    return rows('SELECT e.*, ' . EXAM_FIN_SQL . ' AS fin, (' . EXAM_FIN_SQL . ' <= NOW()) AS termine, cc.classe_id, cc.max_periode, cc.a_examen,
                 c.nom AS classe, o.nom AS opt, co.nom AS cours, u.nom_complet AS enseignant
                 FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN classes c ON c.id = cc.classe_id
                 JOIN options o ON o.id = c.option_id JOIN cours co ON co.id = cc.cours_id JOIN utilisateurs u ON u.id = e.enseignant_id
                 WHERE e.id = ?', [$id])[0] ?? fail('Examen introuvable', 404);
}
function code_etudiant(): string {
    $a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $c = '';
    for ($i = 0; $i < 8; $i++) $c .= $a[random_int(0, strlen($a) - 1)];
    return $c;
}
function definir_code(int $etudiantId): string {
    $c = code_etudiant();
    db()->prepare('UPDATE etudiants SET password_hash = ?, mdp_a_changer = 1 WHERE id = ?')->execute([password_hash($c, PASSWORD_DEFAULT), $etudiantId]);
    return $c;
}

switch ($action) {
    case 'stats':
        auto_soumettre_expirees();
        ok(exam_stats(null));

    case 'liste':
        $st = (string)($_GET['statut'] ?? 'a_verifier');
        $sql = 'SELECT e.id, e.titre, e.statut, e.date_debut, UNIX_TIMESTAMP(e.date_debut) AS debut_ts, e.type_evaluation, e.transmis_le, e.valide_le, e.publie_le,
                u.nom_complet AS enseignant, c.nom AS classe, o.nom AS opt, co.nom AS cours,
                (SELECT COALESCE(SUM(q.points), 0) FROM examen_questions q WHERE q.examen_id = e.id) AS total,
                (SELECT COUNT(*) FROM examen_copies k WHERE k.examen_id = e.id) AS copies,
                (SELECT ROUND(AVG(k.note_finale), 2) FROM examen_copies k WHERE k.examen_id = e.id AND k.note_finale IS NOT NULL) AS moyenne
                FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN classes c ON c.id = cc.classe_id
                JOIN options o ON o.id = c.option_id JOIN cours co ON co.id = cc.cours_id JOIN utilisateurs u ON u.id = e.enseignant_id';
        $p = [];
        if ($st === 'a_verifier') { $sql .= " WHERE e.statut IN ('transmis','accepte')"; }
        elseif ($st !== '') { $sql .= ' WHERE e.statut = ?'; $p[] = $st; }
        else { $sql .= " WHERE e.statut <> 'brouillon'"; }
        ok(rows($sql . ' ORDER BY e.date_debut DESC LIMIT 300', $p));

    case 'detail':
        $e = exam_dir((int)($_GET['id'] ?? 0));
        $copies = rows('SELECT c.id, c.statut, c.etat_ia, c.note_ia, c.note_finale, c.soumis_le, c.auto_soumise, c.transfere, s.matricule, s.nom, s.postnom, s.prenom
                        FROM examen_copies c JOIN etudiants s ON s.id = c.etudiant_id WHERE c.examen_id = ? ORDER BY s.nom, s.postnom', [$e['id']]);
        $absents = rows('SELECT s.matricule, s.nom, s.postnom, s.prenom FROM etudiants s WHERE s.classe_id = ? AND s.archive = 0
                         AND NOT EXISTS (SELECT 1 FROM examen_copies k WHERE k.examen_id = ? AND k.etudiant_id = s.id) ORDER BY s.nom', [$e['classe_id'], $e['id']]);
        $hist = rows("SELECT h.created_at, h.action, h.details, u.username FROM historique h LEFT JOIN utilisateurs u ON u.id = h.utilisateur_id
                      WHERE h.entite = 'examen' AND h.entite_id = ? ORDER BY h.id DESC LIMIT 100", [$e['id']]);
        ok(['examen' => $e, 'total' => exam_total((int)$e['id']), 'copies' => $copies, 'absents' => $e['termine'] ? $absents : [], 'historique' => $hist, 'seuil' => seuil()]);

    case 'copie':
        $c = rows('SELECT * FROM examen_copies WHERE id = ?', [(int)($_GET['id'] ?? 0)])[0] ?? fail('Copie introuvable', 404);
        $s = rows('SELECT matricule, nom, postnom, prenom FROM etudiants WHERE id = ?', [$c['etudiant_id']])[0];
        $lignes = rows('SELECT q.ordre, q.type, q.enonce, q.points, q.options, r.reponse, r.points_ia, r.points_final, r.commentaire_enseignant, r.ambigu
                        FROM examen_questions q LEFT JOIN examen_reponses r ON r.question_id = q.id AND r.copie_id = ? WHERE q.examen_id = ? ORDER BY q.ordre, q.id', [$c['id'], $c['examen_id']]);
        foreach ($lignes as &$l) {
            $l['options'] = liste_json($l['options']);
            $l['choisies'] = $l['type'] === 'qcm' ? qcm_indices($l['reponse']) : [];
        }
        unset($l);
        ok(['copie' => $c, 'etudiant' => $s, 'lignes' => $lignes, 'total' => exam_total((int)$c['examen_id'])]);

    case 'decider':
        $id = (int)($in['id'] ?? 0);
        $d = (string)($in['decision'] ?? '');
        $com = trim((string)($in['commentaire'] ?? ''));
        $e = exam_dir($id);
        if ($d === 'accepter') {
            if ($e['statut'] !== 'transmis') fail('Statut actuel incompatible : ' . $e['statut'], 409);
            $pdo->prepare('UPDATE examens SET statut = ?, commentaire_directeur = ? WHERE id = ?')->execute(['accepte', $com ?: null, $id]);
            log_action('examen_accepte', 'examen', $id, $com);
            ok();
        }
        if ($d === 'retourner') {
            if (!in_array($e['statut'], ['transmis', 'accepte'], true)) fail('Statut actuel incompatible : ' . $e['statut'], 409);
            if ($com === '') fail('Un commentaire est obligatoire pour retourner la correction à l’enseignant.');
            $pdo->prepare('UPDATE examens SET statut = ?, commentaire_directeur = ? WHERE id = ?')->execute(['a_corriger', $com, $id]);
            log_action('examen_retourne', 'examen', $id, $com);
            ok();
        }
        if ($d === 'valider') {
            if (!in_array($e['statut'], ['transmis', 'accepte'], true)) fail('Statut actuel incompatible : ' . $e['statut'], 409);
            if (one('SELECT COUNT(*) FROM examen_copies WHERE examen_id = ? AND statut <> ?', [$id, 'verifiee'])) fail('Certaines copies ne sont pas vérifiées par l’enseignant.');
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE examens SET statut = ?, commentaire_directeur = ?, valide_le = NOW() WHERE id = ?')->execute(['valide', $com ?: null, $id]);
                $r = transferer_notes($id);   // notes copiées dans les cases du bulletin, sans doublon ni écrasement
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                fail($ex instanceof RuntimeException ? $ex->getMessage() : 'Validation impossible : ' . mb_substr($ex->getMessage(), 0, 150));
            }
            log_action('examen_valide', 'examen', $id, 'transfert bulletin ' . $r['colonne'] . ' : ' . $r['transferees'] . ' note(s), ' . $r['deja_presentes'] . ' déjà présente(s), ' . count($r['conflits']) . ' conflit(s)');
            ok($r);
        }
        fail('Décision inconnue');

    case 'publier':
        $id = (int)($in['id'] ?? 0);
        $e = exam_dir($id);
        if ($e['statut'] !== 'valide') fail('Validez d’abord l’examen (les notes sont alors transférées dans les bulletins).', 409);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE examens SET statut = ?, publie_le = NOW() WHERE id = ?')->execute(['resultats_publies', $id]);
            $msg = 'Vos résultats de « ' . $e['titre'] . ' » (' . $e['cours'] . ') sont disponibles dans « Mes examens ».';
            $n = $pdo->prepare('INSERT INTO notifications(etudiant_id, titre, message) SELECT s.id, ?, ? FROM etudiants s WHERE s.classe_id = ? AND s.archive = 0');
            $n->execute(['Résultats publiés', mb_substr($msg, 0, 500), $e['classe_id']]);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            fail('Publication impossible');
        }
        log_action('examen_publie_resultats', 'examen', $id, $n->rowCount() . ' notification(s)');
        ok(['notifications' => $n->rowCount()]);

    case 'depublier':
        $id = (int)($in['id'] ?? 0);
        $e = exam_dir($id);
        if ($e['statut'] !== 'resultats_publies') fail('Statut actuel incompatible : ' . $e['statut'], 409);
        $pdo->prepare('UPDATE examens SET statut = ?, publie_le = NULL WHERE id = ?')->execute(['valide', $id]);
        log_action('examen_depublie_resultats', 'examen', $id);
        ok();

    // ---- Intelligence artificielle ----
    case 'ia_params':
        $f = ia_fournisseur();
        $liste = [];
        foreach (ia_fournisseurs() as $k => $v) {
            $cle = ia_cle($k);
            $liste[] = ['id' => $k, 'nom' => $v['nom'], 'modele' => ia_modele($k), 'modele_defaut' => $v['modele'], 'lien' => $v['lien'],
                        'cle_definie' => $cle !== '', 'cle_fin' => $cle !== '' ? substr($cle, -4) : ''];
        }
        ok(['actif' => param('ia_actif', '1') === '1', 'fournisseur' => $f, 'fournisseurs' => $liste,
            'disponible' => ia_disponible(), 'cle_definie' => ia_cle() !== '', 'modele' => ia_modele()]);

    case 'ia_param_save':
        $f = (string)($in['fournisseur'] ?? '');
        if (!isset(ia_fournisseurs()[$f])) fail('Fournisseur IA inconnu.');
        $modele = trim((string)($in['modele'] ?? ''));
        if ($modele !== '' && !preg_match('#^[A-Za-z0-9._:/-]{3,100}$#', $modele)) fail('Nom de modèle invalide.');
        $cle = trim((string)($in['cle'] ?? ''));
        if ($cle !== '' && !preg_match('/^[\x21-\x7E]{10,250}$/', $cle)) fail('Clé API invalide (10 à 250 caractères, sans espace).');
        set_param('ia_fournisseur', $f);
        set_param('ia_modele_' . $f, $modele);
        set_param('ia_actif', ((string)($in['actif'] ?? '1')) === '0' ? '0' : '1');
        if ($cle !== '') set_param('ia_cle_' . $f, $cle);
        log_action('ia_param', 'parametre', null, $f);
        ok();

    case 'ia_modeles':
        $f = (string)($in['fournisseur'] ?? ia_fournisseur());
        if (!isset(ia_fournisseurs()[$f])) fail('Fournisseur IA inconnu.');
        $cle = trim((string)($in['cle'] ?? '')) ?: ia_cle($f);
        if ($cle === '') fail('Saisissez d’abord la clé API.');
        try {
            ok(['modeles' => ia_lister_modeles($f, $cle)]);
        } catch (RuntimeException $ex) {
            fail($ex->getMessage());
        }

    case 'ia_test':
        // Teste les valeurs du formulaire (même si elles ne sont pas encore enregistrées)
        $f = (string)($in['fournisseur'] ?? ia_fournisseur());
        if (!isset(ia_fournisseurs()[$f])) fail('Fournisseur IA inconnu.');
        $cle = trim((string)($in['cle'] ?? ''));
        $modele = trim((string)($in['modele'] ?? ''));
        if ($cle === '' && ia_cle($f) === '') fail('Collez d’abord votre clé API.');
        try {
            $t = ia_appel('Réponds uniquement par le mot OK.', 'Test de connexion.', 256, ['f' => $f, 'cle' => $cle, 'modele' => $modele]);
        } catch (Throwable $ex) {
            ok(['ok' => false, 'erreur' => $ex->getMessage()]);
        }
        ok(['ok' => true, 'reponse' => mb_substr(trim($t), 0, 40), 'modele' => $modele !== '' ? $modele : ia_modele($f)]);

    // ---- Accès des étudiants (matricule + code remis par la Direction) ----
    case 'code_etudiant':
        $id = (int)($in['id'] ?? 0);
        $s = rows('SELECT matricule, nom, postnom FROM etudiants WHERE id = ? AND archive = 0', [$id])[0] ?? fail('Étudiant introuvable', 404);
        $code = definir_code($id);
        log_action('code_etudiant', 'etudiant', $id);
        ok(['matricule' => $s['matricule'], 'nom' => trim($s['nom'] . ' ' . ($s['postnom'] ?? '')), 'code' => $code]);

    case 'codes_classe':
        $cl = (int)($in['classe_id'] ?? 0);
        $tous = !empty($in['tous']);
        $liste = [];
        foreach (rows('SELECT id, matricule, nom, postnom, prenom, password_hash FROM etudiants WHERE classe_id = ? AND archive = 0 ORDER BY nom, postnom', [$cl]) as $s) {
            if (!$tous && !empty($s['password_hash'])) continue;
            $liste[] = ['matricule' => $s['matricule'], 'nom' => trim($s['nom'] . ' ' . ($s['postnom'] ?? '') . ' ' . ($s['prenom'] ?? '')), 'code' => definir_code((int)$s['id'])];
        }
        log_action('codes_classe', 'classe', $cl, count($liste) . ' code(s) généré(s)');
        ok($liste);
}
fail('Action inconnue');
