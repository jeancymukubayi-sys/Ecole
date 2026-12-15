<?php
declare(strict_types=1);

function seuil(): float {
    $s = db()->prepare('SELECT valeur FROM parametres WHERE cle = ?');
    $s->execute(['seuil_validation']);
    $v = $s->fetchColumn();
    return $v === false ? 50.0 : (float)$v;
}

function param(string $cle, string $defaut = ''): string {
    $s = db()->prepare('SELECT valeur FROM parametres WHERE cle = ?');
    $s->execute([$cle]);
    $v = $s->fetchColumn();
    return $v === false ? $defaut : (string)$v;
}

// Colonnes du bulletin : p1, p2, e1 (examen S1), s1 (total S1), p3, p4, e2, s2, tg (total general)
function bulletin(int $etudiantId): ?array {
    $pdo = db();
    $s = $pdo->prepare('SELECT e.id, e.matricule, e.nom, e.postnom, e.prenom, e.sexe, e.date_naissance, e.lieu_naissance,
        e.classe_id, c.nom AS classe, o.nom AS option_nom, a.libelle AS annee
        FROM etudiants e JOIN classes c ON c.id = e.classe_id JOIN options o ON o.id = c.option_id
        JOIN annees_scolaires a ON a.id = c.annee_id WHERE e.id = ?');
    $s->execute([$etudiantId]);
    $et = $s->fetch();
    if (!$et) return null;

    $q = $pdo->prepare('SELECT cc.max_periode, cc.a_examen, co.nom AS cours, k.p1, k.p2, k.e1, k.p3, k.p4, k.e2
        FROM classe_cours cc JOIN cours co ON co.id = cc.cours_id
        LEFT JOIN cotes k ON k.classe_cours_id = cc.id AND k.etudiant_id = ?
        WHERE cc.classe_id = ? ORDER BY cc.ordre, co.nom');
    $q->execute([$etudiantId, $et['classe_id']]);

    $six = ['p1', 'p2', 'e1', 'p3', 'p4', 'e2'];
    $neuf = ['p1', 'p2', 'e1', 's1', 'p3', 'p4', 'e2', 's2', 'tg'];
    $maxc = array_fill_keys($neuf, 0.0);
    $tot = array_fill_keys($neuf, 0.0);
    $lignes = [];
    $T = 0.0;
    $M = 0.0;
    foreach ($q->fetchAll() as $r) {
        $mp = (float)$r['max_periode'];
        $ex = $r['a_examen'] ? 2 * $mp : 0.0;
        $max = ['p1' => $mp, 'p2' => $mp, 'e1' => $ex, 'p3' => $mp, 'p4' => $mp, 'e2' => $ex];
        $pts = [];
        foreach ($max as $k => $m) {
            $pts[$k] = $r[$k] === null ? null : (float)$r[$k];
            $maxc[$k] += $m;
            $tot[$k] += (float)$pts[$k];
        }
        $s1 = (float)$pts['p1'] + (float)$pts['p2'] + (float)$pts['e1'];
        $s2 = (float)$pts['p3'] + (float)$pts['p4'] + (float)$pts['e2'];
        $mt = array_sum($max);
        $lignes[] = [
            'cours' => $r['cours'], 'mp' => $mp, 'a_examen' => (bool)$r['a_examen'],
            'points' => $pts, 'max' => $max,
            'sem1' => $s1, 'sem2' => $s2, 'total' => $s1 + $s2, 'maximum' => $mt,
        ];
        $T += $s1 + $s2;
        $M += $mt;
    }
    $fin = function (array $c): array {
        $c['s1'] = $c['p1'] + $c['p2'] + $c['e1'];
        $c['s2'] = $c['p3'] + $c['p4'] + $c['e2'];
        $c['tg'] = $c['s1'] + $c['s2'];
        return $c;
    };
    $maxc = $fin($maxc);
    $tot = $fin($tot);
    $pc = [];
    foreach ($neuf as $k) {
        $pc[$k] = $maxc[$k] > 0 ? round($tot[$k] / $maxc[$k] * 100, 1) : null;
    }

    // Place de l'eleve parmi les eleves de sa classe, pour chaque colonne
    $ids = $pdo->prepare('SELECT id FROM etudiants WHERE classe_id = ? AND archive = 0');
    $ids->execute([$et['classe_id']]);
    $sum = [];
    foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $sum[(int)$id] = array_fill_keys($six, 0.0);
    }
    if (!isset($sum[$etudiantId])) $sum[$etudiantId] = array_fill_keys($six, 0.0);
    $q3 = $pdo->prepare('SELECT k.etudiant_id AS id, SUM(IFNULL(k.p1,0)) AS p1, SUM(IFNULL(k.p2,0)) AS p2, SUM(IFNULL(k.e1,0)) AS e1,
        SUM(IFNULL(k.p3,0)) AS p3, SUM(IFNULL(k.p4,0)) AS p4, SUM(IFNULL(k.e2,0)) AS e2
        FROM cotes k JOIN classe_cours cc ON cc.id = k.classe_cours_id WHERE cc.classe_id = ? GROUP BY k.etudiant_id');
    $q3->execute([$et['classe_id']]);
    foreach ($q3->fetchAll() as $r) {
        $id = (int)$r['id'];
        if (!isset($sum[$id])) continue;
        foreach ($six as $k) $sum[$id][$k] = (float)$r[$k];
    }
    foreach ($sum as $id => $v) {
        $sum[$id]['s1'] = $v['p1'] + $v['p2'] + $v['e1'];
        $sum[$id]['s2'] = $v['p3'] + $v['p4'] + $v['e2'];
        $sum[$id]['tg'] = $sum[$id]['s1'] + $sum[$id]['s2'];
    }
    $rangs = [];
    foreach ($neuf as $k) {
        $mine = $sum[$etudiantId][$k];
        $rang = 1;
        foreach ($sum as $id => $v) {
            if ($id !== $etudiantId && $v[$k] > $mine) $rang++;
        }
        $rangs[$k] = $rang;
    }

    $pct = $M > 0 ? round($T / $M * 100, 2) : 0.0;
    $seuil = seuil();
    return [
        'etudiant' => $et,
        'lignes' => $lignes,
        'colonnes' => ['maxima' => $maxc, 'totaux' => $tot, 'pourcentages' => $pc, 'rangs' => $rangs, 'effectif' => count($sum)],
        'resume' => [
            'total' => $T, 'maximum' => $M,
            'pourcentage' => $pct,
            'moyenne' => round($pct / 5, 2),          // moyenne sur 20
            'decision' => $pct >= $seuil ? 'V' : 'NV',
            'seuil' => $seuil,
        ],
    ];
}
