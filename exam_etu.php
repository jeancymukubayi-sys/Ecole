<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$eid = require_student();
require_once __DIR__ . '/../includes/examens.php';
$pdo = db();
$in = input();
$action = $_GET['action'] ?? ($in['action'] ?? '');
$classeId = (int)one('SELECT classe_id FROM etudiants WHERE id = ?', [$eid]);

// Examen destiné à CET étudiant (même classe/option/cours), jamais en brouillon. Aucune réponse correcte n'est lue ici.
function examen_etudiant(int $id): array {
    global $classeId;
    return rows('SELECT e.id, e.titre, e.consignes, e.statut, e.duree_minutes, e.date_debut, UNIX_TIMESTAMP(e.date_debut) AS debut_ts, ' . EXAM_FIN_SQL . ' AS fin, co.nom AS cours,
                 TIMESTAMPDIFF(SECOND, NOW(), ' . EXAM_FIN_SQL . ') AS reste, (e.date_debut > NOW()) AS a_venir
                 FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN cours co ON co.id = cc.cours_id
                 WHERE e.id = ? AND cc.classe_id = ? AND e.statut <> ?', [$id, $classeId, 'brouillon'])[0]
        ?? fail('Cet examen ne vous est pas destiné.', 403);
}
// Enregistre les réponses reçues (uniquement pour les questions de cet examen, copie en cours, temps non écoulé)
function enregistrer_reponses(int $copieId, int $examId, array $answers): void {
    $pdo = db();
    $qs = rows('SELECT id, type, options FROM examen_questions WHERE examen_id = ?', [$examId]);
    $up = $pdo->prepare('INSERT INTO examen_reponses(copie_id, question_id, reponse) VALUES(?,?,?) ON DUPLICATE KEY UPDATE reponse = VALUES(reponse)');
    foreach ($qs as $q) {
        $qid = (int)$q['id'];
        if (!array_key_exists((string)$qid, $answers) && !array_key_exists($qid, $answers)) continue;
        $v = $answers[$qid] ?? $answers[(string)$qid];
        if ($q['type'] === 'qcm') {
            $n = count(liste_json($q['options']));
            $sel = [];
            foreach ((array)$v as $i) if (is_numeric($i) && (int)$i >= 0 && (int)$i < $n) $sel[(int)$i] = true;
            $sel = array_keys($sel);
            sort($sel);
            $v = $sel ? json_encode($sel) : null;
        } else {
            $v = mb_substr(is_array($v) ? '' : (string)$v, 0, 20000);
            if (trim($v) === '') $v = null;
        }
        $up->execute([$copieId, $qid, $v]);
    }
}

auto_soumettre_expirees();   // copies dont le temps est écoulé : soumission automatique

switch ($action) {
    case 'liste':
        $r = rows('SELECT e.id, e.titre, e.statut, e.duree_minutes, e.date_debut, UNIX_TIMESTAMP(e.date_debut) AS debut_ts, TIMESTAMPDIFF(SECOND, NOW(), e.date_debut) AS debut_dans, ' . EXAM_FIN_SQL . ' AS fin, co.nom AS cours, o.nom AS opt, cl.nom AS classe,
                   CASE WHEN e.date_debut > NOW() THEN \'a_venir\' WHEN ' . EXAM_FIN_SQL . ' > NOW() THEN \'en_cours\' ELSE \'termine\' END AS phase,
                   k.statut AS copie_statut, (SELECT COUNT(*) FROM examen_questions q WHERE q.examen_id = e.id) AS nb_questions
                   FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN classes cl ON cl.id = cc.classe_id
                   JOIN options o ON o.id = cl.option_id JOIN cours co ON co.id = cc.cours_id
                   LEFT JOIN examen_copies k ON k.examen_id = e.id AND k.etudiant_id = ?
                   WHERE cc.classe_id = ? AND e.statut <> ? ORDER BY e.date_debut DESC', [$eid, $classeId, 'brouillon']);
        foreach ($r as &$x) {
            $x['resultat'] = $x['statut'] === 'resultats_publies';
            $x['etat'] = $x['copie_statut'] !== null ? ($x['copie_statut'] === 'en_cours' ? 'en_cours' : 'soumis')
                : ($x['phase'] === 'termine' ? 'absent' : 'non_commence');
            unset($x['statut'], $x['copie_statut']);
        }
        unset($x);
        ok($r);

    case 'demarrer':
        $e = examen_etudiant((int)($in['examen_id'] ?? 0));
        $copie = rows('SELECT id, statut FROM examen_copies WHERE examen_id = ? AND etudiant_id = ?', [$e['id'], $eid])[0] ?? null;
        if ($copie && $copie['statut'] !== 'en_cours') fail('Vous avez déjà soumis votre copie.', 409);
        if (!$copie) {
            if ($e['statut'] !== 'publie') fail('Cet examen n’est pas ouvert.', 409);
            if ($e['a_venir']) fail('L’examen n’a pas encore commencé.', 409);
            if ((int)$e['reste'] <= 0) fail('Le temps de l’examen est écoulé.', 409);
            $pdo->prepare('INSERT IGNORE INTO examen_copies(examen_id, etudiant_id, debut_le) VALUES(?,?,NOW())')->execute([$e['id'], $eid]);
            $copie = rows('SELECT id, statut FROM examen_copies WHERE examen_id = ? AND etudiant_id = ?', [$e['id'], $eid])[0];
            log_action('examen_debut', 'examen', (int)$e['id'], 'etudiant ' . $eid);
        }
        if ((int)$e['reste'] <= 0) fail('Le temps de l’examen est écoulé.', 409);
        // Questions SANS corrigé, SANS critères
        $qs = rows('SELECT id, ordre, type, enonce, points, options FROM examen_questions WHERE examen_id = ? ORDER BY ordre, id', [$e['id']]);
        $rep = [];
        foreach (rows('SELECT question_id, reponse FROM examen_reponses WHERE copie_id = ?', [$copie['id']]) as $r) $rep[(int)$r['question_id']] = $r['reponse'];
        foreach ($qs as &$q) {
            $q['options'] = liste_json($q['options']);
            $q['reponse'] = $q['type'] === 'qcm' ? qcm_indices($rep[(int)$q['id']] ?? null) : ($rep[(int)$q['id']] ?? '');
        }
        unset($q);
        ok(['examen' => ['id' => (int)$e['id'], 'titre' => $e['titre'], 'cours' => $e['cours'], 'consignes' => $e['consignes'], 'duree_minutes' => (int)$e['duree_minutes'], 'reste' => (int)$e['reste']],
            'questions' => $qs]);

    case 'enregistrer':
        $e = examen_etudiant((int)($in['examen_id'] ?? 0));
        $copie = rows('SELECT id, statut FROM examen_copies WHERE examen_id = ? AND etudiant_id = ?', [$e['id'], $eid])[0] ?? fail('Copie introuvable', 404);
        if ($copie['statut'] !== 'en_cours') fail('Copie déjà soumise : modification impossible.', 409);
        if ((int)$e['reste'] < -10) fail('Le temps est écoulé : votre copie a été soumise automatiquement.', 409);
        enregistrer_reponses((int)$copie['id'], (int)$e['id'], (array)($in['reponses'] ?? []));
        ok(['reste' => max(0, (int)$e['reste'])]);

    case 'soumettre':
        $e = examen_etudiant((int)($in['examen_id'] ?? 0));
        $copie = rows('SELECT id, statut FROM examen_copies WHERE examen_id = ? AND etudiant_id = ?', [$e['id'], $eid])[0] ?? fail('Copie introuvable', 404);
        if ($copie['statut'] !== 'en_cours') ok(['deja' => true]);
        if ((int)$e['reste'] >= -10) enregistrer_reponses((int)$copie['id'], (int)$e['id'], (array)($in['reponses'] ?? []));
        $auto = (int)$e['reste'] < 0;
        soumettre_copie((int)$copie['id'], $auto);
        log_action('examen_soumis', 'examen', (int)$e['id'], 'etudiant ' . $eid . ($auto ? ' (temps écoulé)' : ''));
        // Réponse immédiate à l'étudiant ; la correction provisoire par l'IA se fait ensuite en arrière-plan
        respond_and_continue(['soumis' => true], 300);
        corriger_copie((int)$copie['id']);
        exit;

    case 'resultat':
        $e = examen_etudiant((int)($_GET['examen_id'] ?? 0));
        if ($e['statut'] !== 'resultats_publies') fail('Les résultats ne sont pas encore publiés.', 403);
        $c = rows('SELECT id, note_finale, observation_enseignant FROM examen_copies WHERE examen_id = ? AND etudiant_id = ? AND statut = ?', [$e['id'], $eid, 'verifiee'])[0] ?? null;
        if (!$c) ok(['absent' => true, 'titre' => $e['titre'], 'cours' => $e['cours']]);
        // Points par question et commentaires de l'enseignant ; jamais le corrigé ni les critères
        $lignes = rows('SELECT q.ordre, q.enonce, q.points, r.points_final AS obtenus, r.commentaire_enseignant AS commentaire
                        FROM examen_questions q LEFT JOIN examen_reponses r ON r.question_id = q.id AND r.copie_id = ? WHERE q.examen_id = ? ORDER BY q.ordre, q.id', [$c['id'], $e['id']]);
        ok(['absent' => false, 'titre' => $e['titre'], 'cours' => $e['cours'], 'note' => (float)$c['note_finale'], 'total' => exam_total((int)$e['id']),
            'observation' => $c['observation_enseignant'], 'lignes' => $lignes]);

    case 'notifications':
        $r = rows('SELECT id, titre, message, lu, created_at FROM notifications WHERE etudiant_id = ? ORDER BY id DESC LIMIT 30', [$eid]);
        ok($r);

    case 'notifications_lues':
        $pdo->prepare('UPDATE notifications SET lu = 1 WHERE etudiant_id = ?')->execute([$eid]);
        ok();
}
fail('Action inconnue');
