<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('enseignant');
require_once __DIR__ . '/../includes/examens.php';
$pdo = db();
$uid = (int)$_SESSION['uid'];
$in = input();
$action = $_GET['action'] ?? ($in['action'] ?? '');

// Un enseignant n'accède qu'à SES examens (et seulement tant que le cours lui est attribué)
function mon_examen(int $id): array {
    global $uid;
    $r = rows('SELECT e.*, ' . EXAM_FIN_SQL . ' AS fin, UNIX_TIMESTAMP(e.date_debut) AS debut_ts, UNIX_TIMESTAMP(' . EXAM_FIN_SQL . ') AS fin_ts, cc.classe_id, cc.max_periode, cc.a_examen, c.nom AS classe, o.nom AS opt, co.nom AS cours,
               (e.date_debut > NOW()) AS a_venir, (' . EXAM_FIN_SQL . ' <= NOW()) AS termine
               FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN classes c ON c.id = cc.classe_id
               JOIN options o ON o.id = c.option_id JOIN cours co ON co.id = cc.cours_id
               WHERE e.id = ? AND e.enseignant_id = ? AND EXISTS (SELECT 1 FROM attributions a WHERE a.enseignant_id = e.enseignant_id AND a.classe_id = cc.classe_id AND a.cours_id = cc.cours_id)', [$id, $uid])[0]
        ?? fail('Examen introuvable ou non autorisé.', 404);
    return $r;
}
function ma_copie(int $copieId): array {
    $c = rows('SELECT * FROM examen_copies WHERE id = ?', [$copieId])[0] ?? fail('Copie introuvable', 404);
    mon_examen((int)$c['examen_id']);
    return $c;
}
function question_valide(array $in): array {
    $type = (string)($in['type'] ?? '');
    if (!in_array($type, ['qcm', 'courte', 'developpement', 'pratique'], true)) fail('Type de question invalide.');
    $enonce = trim((string)($in['enonce'] ?? ''));
    if ($enonce === '' || mb_strlen($enonce) > 5000) fail('Énoncé obligatoire (5000 caractères maximum).');
    $pts = (float)($in['points'] ?? 0);
    if ($pts <= 0 || $pts > 1000) fail('Le nombre de points doit être supérieur à 0.');
    $options = null; $bonne = null;
    $criteres = trim((string)($in['criteres'] ?? '')) ?: null;
    if ($type === 'qcm') {
        $opts = array_values(array_filter(array_map(fn($x) => trim((string)$x), (array)($in['options'] ?? [])), fn($x) => $x !== ''));
        if (count($opts) < 2 || count($opts) > 10) fail('Un QCM doit avoir entre 2 et 10 propositions.');
        $bons = array_values(array_unique(array_map('intval', (array)($in['bonnes'] ?? []))));
        sort($bons);
        if (!$bons) fail('Cochez au moins une bonne réponse.');
        foreach ($bons as $b) if ($b < 0 || $b >= count($opts)) fail('Bonne réponse invalide.');
        $options = json_encode($opts, JSON_UNESCAPED_UNICODE);
        $bonne = json_encode($bons);
    } else {
        $bonne = trim((string)($in['bonne_reponse'] ?? '')) ?: null;
        if ($type === 'courte' && $bonne === null) fail('Indiquez la réponse attendue (plusieurs réponses acceptées : une par ligne).');
        if (($type === 'developpement' || $type === 'pratique') && $bonne === null && $criteres === null) fail('Indiquez le corrigé et/ou les critères de correction.');
    }
    return [$type, $enonce, round($pts, 2), $options, $bonne, $criteres];
}

switch ($action) {
    case 'contexte':
        // Classe + option + cours attribués à l'enseignant
        ok(rows('SELECT cc.id, c.nom AS classe, o.nom AS opt, co.nom AS cours, cc.cours_id, cc.max_periode, cc.a_examen
                 FROM attributions a JOIN classe_cours cc ON cc.classe_id = a.classe_id AND cc.cours_id = a.cours_id
                 JOIN classes c ON c.id = cc.classe_id JOIN options o ON o.id = c.option_id JOIN cours co ON co.id = cc.cours_id
                 WHERE a.enseignant_id = ? AND c.archive = 0 ORDER BY c.nom, co.nom', [$uid]));

    case 'stats':
        ok(exam_stats($uid));

    case 'liste':
        auto_soumettre_expirees();
        ok(rows('SELECT e.id, e.titre, e.statut, e.date_debut, UNIX_TIMESTAMP(e.date_debut) AS debut_ts, TIMESTAMPDIFF(SECOND, NOW(), e.date_debut) AS debut_dans, e.duree_minutes, e.type_evaluation, ' . EXAM_FIN_SQL . ' AS fin,
                 c.nom AS classe, o.nom AS opt, co.nom AS cours,
                 CASE WHEN e.date_debut > NOW() THEN \'a_venir\' WHEN ' . EXAM_FIN_SQL . ' > NOW() THEN \'en_cours\' ELSE \'termine\' END AS phase,
                 (SELECT COUNT(*) FROM examen_copies k WHERE k.examen_id = e.id) AS copies,
                 (SELECT COUNT(*) FROM examen_copies k WHERE k.examen_id = e.id AND k.statut = \'verifiee\') AS verifiees,
                 (SELECT COUNT(*) FROM examen_questions q WHERE q.examen_id = e.id) AS nb_questions
                 FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN classes c ON c.id = cc.classe_id
                 JOIN options o ON o.id = c.option_id JOIN cours co ON co.id = cc.cours_id
                 WHERE e.enseignant_id = ? ORDER BY e.date_debut DESC', [$uid]));

    case 'get':
        $e = mon_examen((int)($_GET['id'] ?? 0));
        $q = rows('SELECT * FROM examen_questions WHERE examen_id = ? ORDER BY ordre, id', [$e['id']]);
        foreach ($q as &$x) { $x['options'] = liste_json($x['options']); $x['bonnes'] = $x['type'] === 'qcm' ? qcm_indices($x['bonne_reponse']) : []; }
        unset($x);
        ok(['examen' => $e, 'questions' => $q, 'total' => exam_total((int)$e['id'])]);

    case 'save':
        $id = (int)($in['id'] ?? 0);
        $ccId = (int)($in['classe_cours_id'] ?? 0);
        $cc = rows('SELECT cc.* FROM classe_cours cc JOIN attributions a ON a.classe_id = cc.classe_id AND a.cours_id = cc.cours_id WHERE cc.id = ? AND a.enseignant_id = ?', [$ccId, $uid])[0]
            ?? fail('Ce cours ne vous est pas attribué.', 403);
        $titre = trim((string)($in['titre'] ?? ''));
        if ($titre === '' || mb_strlen($titre) > 150) fail('Titre obligatoire (150 caractères maximum).');
        $type = (string)($in['type_evaluation'] ?? '');
        if (!isset(EXAM_TYPES_EVAL[$type])) fail('Choisissez le type d’évaluation du bulletin.');
        if (($type === 'e1' || $type === 'e2') && !(int)$cc['a_examen']) fail('Ce cours n’a pas de case « Examen » dans le bulletin.');
        $duree = (int)($in['duree_minutes'] ?? 0);
        if ($duree < 5 || $duree > 600) fail('La durée doit être comprise entre 5 et 600 minutes.');
        // L'heure choisie est celle de l'horloge de l'appareil de l'enseignant : le navigateur envoie l'instant exact (debut_ts),
        // le serveur le convertit dans son propre fuseau. Ainsi « 13h » veut dire 13h sur l'horloge de l'enseignant.
        $ts = (int)($in['debut_ts'] ?? 0);
        if ($ts > 946684800 && $ts < 4102444800) {
            $debut = date('Y-m-d H:i:00', $ts - ($ts % 60));
        } else {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', (string)($in['date_debut'] ?? ''));
            if ($dt === false) fail('Date et heure de l’examen invalides.');
            $debut = $dt->format('Y-m-d H:i:00');
        }
        $consignes = trim((string)($in['consignes'] ?? '')) ?: null;
        if ($id) {
            $e = mon_examen($id);
            if ($e['statut'] !== 'brouillon') fail('Examen déjà publié : retirez-le de la publication pour le modifier.', 409);
            $pdo->prepare('UPDATE examens SET titre=?, classe_cours_id=?, type_evaluation=?, duree_minutes=?, date_debut=?, consignes=? WHERE id=?')
                ->execute([$titre, $ccId, $type, $duree, $debut, $consignes, $id]);
        } else {
            $pdo->prepare('INSERT INTO examens(titre, classe_cours_id, enseignant_id, type_evaluation, duree_minutes, date_debut, consignes) VALUES(?,?,?,?,?,?,?)')
                ->execute([$titre, $ccId, $uid, $type, $duree, $debut, $consignes]);
            $id = (int)$pdo->lastInsertId();
        }
        log_action('examen_save', 'examen', $id, $titre);
        ok(['id' => $id]);

    case 'delete':
        $e = mon_examen((int)($in['id'] ?? 0));
        if ($e['statut'] !== 'brouillon') fail('Seul un brouillon peut être supprimé.', 409);
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM examen_questions WHERE examen_id = ?')->execute([$e['id']]);
        $pdo->prepare('DELETE FROM examens WHERE id = ?')->execute([$e['id']]);
        $pdo->commit();
        log_action('examen_delete', 'examen', (int)$e['id'], (string)$e['titre']);
        ok();

    case 'question_save':
        $e = mon_examen((int)($in['examen_id'] ?? 0));
        if ($e['statut'] !== 'brouillon') fail('Examen publié : les questions ne sont plus modifiables.', 409);
        [$type, $enonce, $pts, $options, $bonne, $criteres] = question_valide($in);
        $qid = (int)($in['id'] ?? 0);
        if ($qid) {
            if (!one('SELECT COUNT(*) FROM examen_questions WHERE id = ? AND examen_id = ?', [$qid, $e['id']])) fail('Question introuvable', 404);
            $pdo->prepare('UPDATE examen_questions SET type=?, enonce=?, points=?, options=?, bonne_reponse=?, criteres=? WHERE id=?')
                ->execute([$type, $enonce, $pts, $options, $bonne, $criteres, $qid]);
        } else {
            $ordre = one('SELECT COALESCE(MAX(ordre), 0) + 1 FROM examen_questions WHERE examen_id = ?', [$e['id']]);
            $pdo->prepare('INSERT INTO examen_questions(examen_id, ordre, type, enonce, points, options, bonne_reponse, criteres) VALUES(?,?,?,?,?,?,?,?)')
                ->execute([$e['id'], $ordre, $type, $enonce, $pts, $options, $bonne, $criteres]);
            $qid = (int)$pdo->lastInsertId();
        }
        if (!empty($in['vers_banque'])) {
            $pdo->prepare('INSERT INTO banque_questions(enseignant_id, cours_id, type, enonce, points, options, bonne_reponse, criteres) VALUES(?,?,?,?,?,?,?,?)')
                ->execute([$uid, $e['cours_id'] ?? one('SELECT cours_id FROM classe_cours WHERE id = ?', [$e['classe_cours_id']]), $type, $enonce, $pts, $options, $bonne, $criteres]);
        }
        log_action('question_save', 'examen', (int)$e['id'], 'question ' . $qid);
        ok(['id' => $qid]);

    case 'question_delete':
        $e = mon_examen((int)($in['examen_id'] ?? 0));
        if ($e['statut'] !== 'brouillon') fail('Examen publié : les questions ne sont plus modifiables.', 409);
        $pdo->prepare('DELETE FROM examen_questions WHERE id = ? AND examen_id = ?')->execute([(int)($in['id'] ?? 0), $e['id']]);
        log_action('question_delete', 'examen', (int)$e['id']);
        ok();

    case 'publier':
        $e = mon_examen((int)($in['id'] ?? 0));
        if ($e['statut'] !== 'brouillon') fail('Cet examen est déjà publié.', 409);
        if (!one('SELECT COUNT(*) FROM examen_questions WHERE examen_id = ?', [$e['id']])) fail('Ajoutez au moins une question avant de publier.');
        if (exam_total((int)$e['id']) <= 0) fail('Le total des points est nul.');
        if (!one('SELECT COUNT(*) FROM examens e WHERE e.id = ? AND ' . EXAM_FIN_SQL . ' > NOW()', [$e['id']])) fail('La date de fin de l’examen est déjà passée : modifiez la date.');
        if (!one('SELECT COUNT(*) FROM etudiants WHERE classe_id = ? AND archive = 0', [$e['classe_id']])) fail('Aucun étudiant dans cette classe.');
        $pdo->prepare('UPDATE examens SET statut = ? WHERE id = ?')->execute(['publie', $e['id']]);
        log_action('examen_publie', 'examen', (int)$e['id'], (string)$e['titre']);
        ok();

    case 'depublier':
        $e = mon_examen((int)($in['id'] ?? 0));
        if ($e['statut'] !== 'publie') fail('Action impossible pour ce statut.', 409);
        if (one('SELECT COUNT(*) FROM examen_copies WHERE examen_id = ?', [$e['id']])) fail('Des étudiants ont déjà commencé : l’examen ne peut plus être modifié.', 409);
        $pdo->prepare('UPDATE examens SET statut = ? WHERE id = ?')->execute(['brouillon', $e['id']]);
        log_action('examen_depublie', 'examen', (int)$e['id']);
        ok();

    // ---- Copies, vérification ----
    case 'copies':
        $e = mon_examen((int)($_GET['id'] ?? 0));
        auto_soumettre_expirees((int)$e['id']);
        $rows = rows('SELECT c.id, c.statut, c.etat_ia, c.erreur_ia, c.soumis_le, c.auto_soumise, c.note_ia, c.note_finale, c.nb_a_verifier, c.transfere,
                      s.matricule, s.nom, s.postnom, s.prenom
                      FROM examen_copies c JOIN etudiants s ON s.id = c.etudiant_id WHERE c.examen_id = ? ORDER BY s.nom, s.postnom', [$e['id']]);
        $absents = rows('SELECT s.matricule, s.nom, s.postnom, s.prenom FROM etudiants s WHERE s.classe_id = ? AND s.archive = 0
                         AND NOT EXISTS (SELECT 1 FROM examen_copies k WHERE k.examen_id = ? AND k.etudiant_id = s.id) ORDER BY s.nom, s.postnom', [$e['classe_id'], $e['id']]);
        $data = ['examen' => $e, 'total' => exam_total((int)$e['id']), 'copies' => $rows, 'absents' => $e['termine'] ? $absents : [],
                 'ia' => ia_disponible()];
        $attente = ia_disponible() ? copies_a_corriger((int)$e['id']) : [];
        if ($attente) {
            // Les copies en attente sont corrigées en arrière-plan ; l'écran se rafraîchit tout seul
            respond_and_continue($data, 600);
            foreach ($attente as $cid) corriger_copie($cid);
            exit;
        }
        ok($data);

    case 'relancer_ia':
        $e = mon_examen((int)($in['id'] ?? 0));
        if (!in_array($e['statut'], ['publie', 'a_corriger'], true)) fail('Correction IA impossible pour ce statut.', 409);
        auto_soumettre_expirees((int)$e['id']);
        $pdo->prepare('UPDATE examen_copies SET etat_ia = ? WHERE examen_id = ? AND statut = ? AND etat_ia = ?')->execute(['attente', $e['id'], 'soumise', 'erreur']);
        $liste = copies_a_corriger((int)$e['id']);
        log_action('ia_relance', 'examen', (int)$e['id'], count($liste) . ' copie(s)');
        respond_and_continue(['n' => count($liste), 'ia' => ia_disponible()], 600);
        foreach ($liste as $cid) corriger_copie($cid);
        exit;

    case 'copie':
        $c = ma_copie((int)($_GET['id'] ?? 0));
        $e = mon_examen((int)$c['examen_id']);
        $s = rows('SELECT matricule, nom, postnom, prenom FROM etudiants WHERE id = ?', [$c['etudiant_id']])[0];
        $lignes = rows('SELECT q.id AS question_id, q.ordre, q.type, q.enonce, q.points, q.options, q.bonne_reponse, q.criteres,
                        r.reponse, r.points_ia, r.justification_ia, r.ambigu, r.points_final, r.commentaire_enseignant
                        FROM examen_questions q LEFT JOIN examen_reponses r ON r.question_id = q.id AND r.copie_id = ? WHERE q.examen_id = ? ORDER BY q.ordre, q.id', [$c['id'], $e['id']]);
        foreach ($lignes as &$l) {
            $l['options'] = liste_json($l['options']);
            $l['bonnes'] = $l['type'] === 'qcm' ? qcm_indices($l['bonne_reponse']) : [];
            $l['choisies'] = $l['type'] === 'qcm' ? qcm_indices($l['reponse']) : [];
        }
        unset($l);
        $rap = json_decode((string)$c['rapport_ia'], true) ?: [];
        ok(['copie' => $c, 'etudiant' => $s, 'examen' => $e, 'total' => exam_total((int)$e['id']), 'lignes' => $lignes, 'observation_ia' => $rap['observation'] ?? '', 'modele' => $rap['modele'] ?? '']);

    case 'copie_save':
        $c = ma_copie((int)($in['id'] ?? 0));
        $e = mon_examen((int)$c['examen_id']);
        if (!in_array($e['statut'], ['publie', 'a_corriger'], true)) fail('Examen transmis ou validé : vérification verrouillée.', 409);
        if (!$e['termine']) fail('L’examen n’est pas terminé.', 409);
        if ($c['statut'] === 'en_cours') fail('La copie n’est pas encore soumise.', 409);
        if ($c['etat_ia'] === 'en_cours') fail('La correction IA est en cours pour cette copie.', 409);
        $qs = rows('SELECT id, points FROM examen_questions WHERE examen_id = ?', [$e['id']]);
        $pdo->beginTransaction();
        try {
            $note = 0.0; $chg = [];
            $up = $pdo->prepare('UPDATE examen_reponses SET points_final = ?, commentaire_enseignant = ? WHERE copie_id = ? AND question_id = ?');
            $old = rows('SELECT question_id, points_ia, points_final FROM examen_reponses WHERE copie_id = ?', [$c['id']]);
            $oldm = [];
            foreach ($old as $o) $oldm[(int)$o['question_id']] = $o;
            $given = [];
            foreach ((array)($in['lignes'] ?? []) as $l) $given[(int)($l['question_id'] ?? 0)] = $l;
            foreach ($qs as $q) {
                $l = $given[(int)$q['id']] ?? null;
                if ($l === null) throw new RuntimeException('Points manquants pour une question.');
                $p = points_ok($l['points'] ?? null, (float)$q['points']);
                if ($p === null) throw new RuntimeException('Attribuez des points (0 si réponse fausse) à chaque question.');
                $com = mb_substr(trim((string)($l['commentaire'] ?? '')), 0, 500) ?: null;
                $up->execute([$p, $com, $c['id'], $q['id']]);
                $note += $p;
                $o = $oldm[(int)$q['id']] ?? null;
                $avant = $o && $o['points_final'] !== null ? (float)$o['points_final'] : ($o && $o['points_ia'] !== null ? (float)$o['points_ia'] : null);
                if ($avant === null || abs($avant - $p) > 0.001) $chg[] = 'Q' . $q['id'] . ': ' . ($avant ?? '—') . '→' . $p;
            }
            $obs = mb_substr(trim((string)($in['observation'] ?? '')), 0, 1000) ?: null;
            $pdo->prepare('UPDATE examen_copies SET statut = ?, note_finale = ?, observation_enseignant = ?, verifie_le = NOW(), nb_a_verifier = 0 WHERE id = ?')
                ->execute(['verifiee', round($note, 2), $obs, $c['id']]);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            fail($ex instanceof RuntimeException ? $ex->getMessage() : 'Enregistrement impossible : ' . mb_substr($ex->getMessage(), 0, 120));
        }
        log_action('copie_verifiee', 'examen', (int)$e['id'], 'copie ' . $c['id'] . ' note ' . round($note, 2) . ($chg ? ' | ' . implode(', ', array_slice($chg, 0, 12)) : ''));
        ok(['note' => round($note, 2)]);

    case 'valider_toutes':
        // Accepte les points de l'IA pour toutes les copies sans point à vérifier
        $e = mon_examen((int)($in['id'] ?? 0));
        if (!in_array($e['statut'], ['publie', 'a_corriger'], true)) fail('Vérification verrouillée.', 409);
        if (!$e['termine']) fail('L’examen n’est pas terminé.', 409);
        $n = 0;
        $pdo->beginTransaction();
        foreach (rows('SELECT id FROM examen_copies WHERE examen_id = ? AND statut = ? AND etat_ia = ? AND nb_a_verifier = 0', [$e['id'], 'soumise', 'ok']) as $c) {
            $pdo->prepare('UPDATE examen_reponses SET points_final = points_ia WHERE copie_id = ? AND points_ia IS NOT NULL')->execute([$c['id']]);
            $pdo->prepare('UPDATE examen_copies SET statut = ?, note_finale = (SELECT COALESCE(SUM(points_final), 0) FROM examen_reponses WHERE copie_id = ?), verifie_le = NOW() WHERE id = ?')
                ->execute(['verifiee', $c['id'], $c['id']]);
            $n++;
        }
        $pdo->commit();
        log_action('copies_validees_ia', 'examen', (int)$e['id'], $n . ' copie(s) acceptée(s) telles que proposées par l’IA');
        ok(['n' => $n]);

    case 'transmettre':
        $e = mon_examen((int)($in['id'] ?? 0));
        if (!in_array($e['statut'], ['publie', 'a_corriger'], true)) fail('Cet examen a déjà été transmis.', 409);
        if (!$e['termine']) fail('L’examen n’est pas encore terminé.', 409);
        auto_soumettre_expirees((int)$e['id']);
        if (one('SELECT COUNT(*) FROM examen_copies WHERE examen_id = ? AND statut <> ?', [$e['id'], 'verifiee'])) fail('Vérifiez d’abord toutes les copies (certaines ne sont pas encore validées par vous).');
        if (!one('SELECT COUNT(*) FROM examen_copies WHERE examen_id = ?', [$e['id']])) fail('Aucune copie à transmettre.');
        $pdo->prepare('UPDATE examens SET statut = ?, transmis_le = NOW() WHERE id = ?')->execute(['transmis', $e['id']]);
        log_action('examen_transmis', 'examen', (int)$e['id'], (string)$e['titre']);
        ok();

    // ---- Banque de questions ----
    case 'banque_list':
        $q = '%' . trim((string)($_GET['q'] ?? '')) . '%';
        $cours = (int)($_GET['cours_id'] ?? 0);
        $sql = 'SELECT b.*, co.nom AS cours FROM banque_questions b JOIN cours co ON co.id = b.cours_id WHERE b.enseignant_id = ? AND b.enonce LIKE ?';
        $p = [$uid, $q];
        if ($cours) { $sql .= ' AND b.cours_id = ?'; $p[] = $cours; }
        $r = rows($sql . ' ORDER BY b.id DESC LIMIT 200', $p);
        foreach ($r as &$x) { $x['options'] = liste_json($x['options']); $x['bonnes'] = $x['type'] === 'qcm' ? qcm_indices($x['bonne_reponse']) : []; }
        unset($x);
        ok($r);

    case 'banque_utiliser':
        $e = mon_examen((int)($in['examen_id'] ?? 0));
        if ($e['statut'] !== 'brouillon') fail('Examen publié : les questions ne sont plus modifiables.', 409);
        $b = rows('SELECT * FROM banque_questions WHERE id = ? AND enseignant_id = ?', [(int)($in['id'] ?? 0), $uid])[0] ?? fail('Question introuvable', 404);
        $ordre = one('SELECT COALESCE(MAX(ordre), 0) + 1 FROM examen_questions WHERE examen_id = ?', [$e['id']]);
        $pdo->prepare('INSERT INTO examen_questions(examen_id, ordre, type, enonce, points, options, bonne_reponse, criteres) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([$e['id'], $ordre, $b['type'], $b['enonce'], $b['points'], $b['options'], $b['bonne_reponse'], $b['criteres']]);
        ok();

    case 'banque_delete':
        $pdo->prepare('DELETE FROM banque_questions WHERE id = ? AND enseignant_id = ?')->execute([(int)($in['id'] ?? 0), $uid]);
        ok();
}
fail('Action inconnue');
