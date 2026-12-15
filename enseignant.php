<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('enseignant');
$pdo = db();
$uid = (int)$_SESSION['uid'];
$in = input();
$action = $_GET['action'] ?? ($in['action'] ?? '');

// Vérifie que le cours (classe + cours) est bien attribué à cet enseignant
function mon_cc(int $id): array {
    global $uid;
    $s = db()->prepare('SELECT cc.* FROM classe_cours cc JOIN attributions a ON a.classe_id = cc.classe_id AND a.cours_id = cc.cours_id WHERE cc.id = ? AND a.enseignant_id = ?');
    $s->execute([$id, $uid]);
    $r = $s->fetch();
    if (!$r) fail('Ce cours ne vous est pas attribué.', 403);
    return $r;
}
function statut_cc(int $ccId): string {
    $s = db()->prepare('SELECT statut FROM soumissions WHERE classe_cours_id = ?');
    $s->execute([$ccId]);
    return (string)($s->fetchColumn() ?: 'brouillon');
}

switch ($action) {
    case 'classes':
        $s = $pdo->prepare('SELECT DISTINCT c.id, c.nom, o.nom AS opt FROM attributions a JOIN classes c ON c.id = a.classe_id JOIN options o ON o.id = c.option_id WHERE a.enseignant_id = ? AND c.archive = 0 ORDER BY c.nom');
        $s->execute([$uid]);
        json_out(['ok' => true, 'data' => $s->fetchAll()]);

    case 'cours':
        $s = $pdo->prepare('SELECT cc.id, co.nom, cc.max_periode, cc.a_examen, COALESCE(s.statut, ?) AS statut FROM attributions a JOIN classe_cours cc ON cc.classe_id = a.classe_id AND cc.cours_id = a.cours_id JOIN cours co ON co.id = cc.cours_id LEFT JOIN soumissions s ON s.classe_cours_id = cc.id WHERE a.enseignant_id = ? AND a.classe_id = ? ORDER BY cc.ordre');
        $s->execute(['brouillon', $uid, (int)($_GET['classe_id'] ?? 0)]);
        json_out(['ok' => true, 'data' => $s->fetchAll()]);

    case 'etudiants':
        $cc = mon_cc((int)($_GET['cc'] ?? 0));
        $s = $pdo->prepare('SELECT e.id, e.matricule, e.nom, e.postnom, e.prenom, k.p1, k.p2, k.e1, k.p3, k.p4, k.e2 FROM etudiants e LEFT JOIN cotes k ON k.etudiant_id = e.id AND k.classe_cours_id = ? WHERE e.classe_id = ? AND e.archive = 0 ORDER BY e.nom, e.postnom, e.prenom');
        $s->execute([$cc['id'], $cc['classe_id']]);
        $m = $pdo->prepare('SELECT statut, commentaire FROM soumissions WHERE classe_cours_id = ?');
        $m->execute([$cc['id']]);
        json_out(['ok' => true, 'cc' => $cc, 'soumission' => $m->fetch() ?: ['statut' => 'brouillon', 'commentaire' => null], 'data' => $s->fetchAll()]);

    case 'enregistrer':
        $ccId = (int)($in['cc'] ?? 0);
        $cc = mon_cc($ccId);
        if (!in_array(statut_cc($ccId), ['brouillon', 'a_corriger'], true)) fail('Saisie verrouillée : déjà transmise ou validée.', 409);
        $mp = (float)$cc['max_periode'];
        $ex = $cc['a_examen'] ? 2 * $mp : 0.0;
        $max = ['p1' => $mp, 'p2' => $mp, 'e1' => $ex, 'p3' => $mp, 'p4' => $mp, 'e2' => $ex];
        $q = $pdo->prepare('SELECT id FROM etudiants WHERE classe_id = ? AND archive = 0');
        $q->execute([$cc['classe_id']]);
        $valides = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT IGNORE INTO soumissions(classe_cours_id, enseignant_id) VALUES(?,?)')->execute([$ccId, $uid]);
            $up = $pdo->prepare('INSERT INTO cotes(etudiant_id, classe_cours_id, p1, p2, e1, p3, p4, e2, saisi_par) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE p1=VALUES(p1), p2=VALUES(p2), e1=VALUES(e1), p3=VALUES(p3), p4=VALUES(p4), e2=VALUES(e2), saisi_par=VALUES(saisi_par)');
            foreach (($in['rows'] ?? []) as $r) {
                $eid = (int)($r['etudiant_id'] ?? 0);
                if (!isset($valides[$eid])) throw new RuntimeException('Étudiant invalide pour cette classe');
                $vals = [];
                foreach ($max as $k => $m) {
                    $v = $r[$k] ?? null;
                    if ($v === '' || $v === null) { $vals[] = null; continue; }
                    if (!is_numeric($v) || (float)$v < 0 || (float)$v > $m) {
                        throw new RuntimeException('Cote invalide (maximum ' . $m . ')');
                    }
                    $vals[] = round((float)$v, 2);
                }
                $up->execute(array_merge([$eid, $ccId], $vals, [$uid]));
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fail($e instanceof RuntimeException ? $e->getMessage() : 'Erreur lors de l’enregistrement');
        }
        log_action('saisie', 'soumission', $ccId);
        json_out(['ok' => true]);

    case 'transmettre':
        $ccId = (int)($in['cc'] ?? 0);
        mon_cc($ccId);
        if (!in_array(statut_cc($ccId), ['brouillon', 'a_corriger'], true)) fail('Déjà transmis ou validé.', 409);
        $n = $pdo->prepare('SELECT COUNT(*) FROM cotes WHERE classe_cours_id = ? AND (p1 IS NOT NULL OR p2 IS NOT NULL OR e1 IS NOT NULL OR p3 IS NOT NULL OR p4 IS NOT NULL OR e2 IS NOT NULL)');
        $n->execute([$ccId]);
        if ((int)$n->fetchColumn() === 0) fail('Aucune cote enregistrée : saisissez au moins une cote avant de transmettre.');
        $pdo->prepare('INSERT IGNORE INTO soumissions(classe_cours_id, enseignant_id) VALUES(?,?)')->execute([$ccId, $uid]);
        $pdo->prepare('UPDATE soumissions SET statut = ?, commentaire = NULL, transmis_le = NOW(), enseignant_id = ? WHERE classe_cours_id = ?')->execute(['en_attente', $uid, $ccId]);
        log_action('transmission', 'soumission', $ccId);
        json_out(['ok' => true]);

    case 'statuts':
        $s = $pdo->prepare('SELECT s.statut, s.commentaire, s.transmis_le, c.nom AS classe, co.nom AS cours FROM soumissions s JOIN classe_cours cc ON cc.id = s.classe_cours_id JOIN classes c ON c.id = cc.classe_id JOIN cours co ON co.id = cc.cours_id WHERE s.enseignant_id = ? ORDER BY s.updated_at DESC');
        $s->execute([$uid]);
        json_out(['ok' => true, 'data' => $s->fetchAll()]);
}
fail('Action inconnue');
