<?php
declare(strict_types=1);
// Module Examens : logique commune (enseignant, étudiant, directeur)
require_once __DIR__ . '/calc.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/ia.php';

const EXAM_TYPES_EVAL = ['p1' => '1re période', 'p2' => '2e période', 'e1' => 'Examen du 1er semestre', 'p3' => '3e période', 'p4' => '4e période', 'e2' => 'Examen du 2e semestre'];
const EXAM_FIN_SQL = 'DATE_ADD(e.date_debut, INTERVAL e.duree_minutes MINUTE)';

// ---------- Utilitaires ----------
function exam_total(int $examId): float {
    $s = db()->prepare('SELECT COALESCE(SUM(points), 0) FROM examen_questions WHERE examen_id = ?');
    $s->execute([$examId]);
    return (float)$s->fetchColumn();
}
function norm_txt(string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
                    'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', '’' => "'"]);
    $s = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
}
function qcm_indices($json): array {
    $a = json_decode((string)$json, true);
    if (!is_array($a)) return [];
    $o = [];
    foreach ($a as $v) {
        if (is_int($v) || (is_string($v) && ctype_digit($v))) $o[(int)$v] = true;
    }
    $r = array_keys($o);
    sort($r);
    return $r;
}
function liste_json($json): array {
    $a = json_decode((string)$json, true);
    return is_array($a) ? array_values(array_map('strval', $a)) : [];
}
function points_ok($v, float $max): ?float {
    if ($v === null || $v === '') return null;
    if (!is_numeric($v)) throw new RuntimeException('Points invalides');
    $p = (float)$v;
    if ($p < 0 || $p > $max + 0.0001) throw new RuntimeException('Les points doivent être compris entre 0 et ' . $max);
    return round($p, 2);
}
function notifier(int $etudiantId, string $titre, string $msg): void {
    db()->prepare('INSERT INTO notifications(etudiant_id, titre, message) VALUES(?,?,?)')->execute([$etudiantId, $titre, $msg]);
}

// ---------- Soumission des copies ----------
// Soumet une copie : crée les lignes de réponses manquantes (vides), puis verrouille la copie
function soumettre_copie(int $copieId, bool $auto = false): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $c = $pdo->prepare('SELECT examen_id FROM examen_copies WHERE id = ? AND statut = ? FOR UPDATE');
        $c->execute([$copieId, 'en_cours']);
        $exId = $c->fetchColumn();
        if ($exId === false) { $pdo->rollBack(); return false; }
        $pdo->prepare('INSERT IGNORE INTO examen_reponses(copie_id, question_id) SELECT ?, q.id FROM examen_questions q WHERE q.examen_id = ?')
            ->execute([$copieId, (int)$exId]);
        $pdo->prepare('UPDATE examen_copies SET statut = ?, soumis_le = NOW(), auto_soumise = ? WHERE id = ? AND statut = ?')
            ->execute(['soumise', $auto ? 1 : 0, $copieId, 'en_cours']);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
// Soumet automatiquement les copies dont le temps est écoulé. Retourne les identifiants des copies soumises.
function auto_soumettre_expirees(?int $examId = null): array {
    // 15 secondes de tolérance après la fin : laisse le temps à la dernière sauvegarde de l'étudiant d'arriver
    $sql = 'SELECT c.id FROM examen_copies c JOIN examens e ON e.id = c.examen_id WHERE c.statut = ? AND DATE_ADD(' . EXAM_FIN_SQL . ', INTERVAL 15 SECOND) <= NOW()';
    $p = ['en_cours'];
    if ($examId) { $sql .= ' AND e.id = ?'; $p[] = $examId; }
    $ids = [];
    foreach (rows($sql, $p) as $r) {
        if (soumettre_copie((int)$r['id'], true)) $ids[] = (int)$r['id'];
    }
    return $ids;
}

// ---------- Correction par l'IA (provisoire) ----------
// Notation locale (sans IA) : retourne [points, justification] ou null si une évaluation par l'IA est nécessaire
function note_locale(array $q, ?string $rep): ?array {
    $max = (float)$q['points'];
    if ($q['type'] === 'qcm') {
        $choisi = qcm_indices($rep);
        if (!$choisi) return [0.0, 'Aucune proposition cochée.'];
        $bon = qcm_indices($q['bonne_reponse']);
        return $choisi === $bon ? [$max, 'Réponse exacte.'] : [0.0, 'Réponse différente du corrigé.'];
    }
    if (trim((string)$rep) === '') return [0.0, 'Pas de réponse.'];
    if ($q['type'] === 'courte') {
        $n = norm_txt((string)$rep);
        foreach (preg_split('/[\r\n|]+/', (string)$q['bonne_reponse']) ?: [] as $acc) {
            if (trim($acc) !== '' && norm_txt($acc) === $n) return [$max, 'Réponse conforme au corrigé.'];
        }
    }
    return null;
}

function copies_a_corriger(int $examId): array {
    return array_map('intval', array_column(rows('SELECT id FROM examen_copies WHERE examen_id = ? AND statut = ? AND etat_ia = ?', [$examId, 'soumise', 'attente']), 'id'));
}

// Corrige une copie. Retourne true si la correction a été effectuée par cet appel.
function corriger_copie(int $copieId): bool {
    return (bool)with_role('ia', function () use ($copieId): bool {
        $pdo = db();
        $claim = $pdo->prepare('UPDATE examen_copies SET etat_ia = ?, ia_maj = NOW(), erreur_ia = NULL WHERE id = ? AND statut = ? AND (etat_ia IN (?,?) OR (etat_ia = ? AND ia_maj < DATE_SUB(NOW(), INTERVAL 10 MINUTE)))');
        $claim->execute(['en_cours', $copieId, 'soumise', 'attente', 'erreur', 'en_cours']);
        if ($claim->rowCount() === 0) return false;
        try {
            $lignes = rows('SELECT r.id AS rid, r.reponse, q.id AS qid, q.type, q.enonce, q.points, q.bonne_reponse, q.criteres, q.options
                            FROM examen_reponses r JOIN examen_questions q ON q.id = r.question_id WHERE r.copie_id = ? ORDER BY q.ordre, q.id', [$copieId]);
            $res = [];      // rid => [points|null, justification, ambigu]
            $lot = [];
            foreach ($lignes as $l) {
                $loc = note_locale($l, $l['reponse']);
                if ($loc !== null) { $res[(int)$l['rid']] = [$loc[0], $loc[1], false]; continue; }
                $corrige = $l['bonne_reponse'];
                if ($l['type'] === 'qcm') $corrige = null;
                $lot[] = ['id' => (int)$l['rid'], 'type' => $l['type'], 'enonce' => $l['enonce'], 'points_max' => (float)$l['points'],
                          'corrige' => $corrige, 'criteres' => $l['criteres'], 'reponse' => (string)$l['reponse']];
            }
            $obs = '';
            $ia = false;
            if ($lot) {
                if (ia_disponible()) {
                    foreach (array_chunk($lot, 10) as $part) {
                        $r = ia_corriger_lot($part);
                        $ia = true;
                        if ($r['obs'] !== '') $obs = $r['obs'];
                        foreach ($part as $it) {
                            $rid = (int)$it['id'];
                            $res[$rid] = $r['res'][$rid] ?? [null, 'L’IA n’a pas pu évaluer cette réponse : à corriger par l’enseignant.', true];
                        }
                    }
                } else {
                    foreach ($lot as $it) $res[(int)$it['id']] = [null, 'Correction IA non configurée : à corriger par l’enseignant.', true];
                    $obs = 'L’IA n’est pas configurée : seules les questions à correction automatique ont été notées.';
                }
            }
            $pdo->beginTransaction();
            $up = $pdo->prepare('UPDATE examen_reponses SET points_ia = ?, justification_ia = ?, ambigu = ? WHERE id = ?');
            $note = 0.0;
            $aVerifier = 0;
            foreach ($res as $rid => [$p, $just, $amb]) {
                $up->execute([$p, $just, ($amb || $p === null) ? 1 : 0, $rid]);
                if ($p !== null) $note += $p;
                if ($amb || $p === null) $aVerifier++;
            }
            $rapport = json_encode(['observation' => $obs, 'modele' => $ia ? ia_modele() : 'correction locale', 'date' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE);
            $pdo->prepare('UPDATE examen_copies SET etat_ia = ?, ia_maj = NOW(), note_ia = ?, nb_a_verifier = ?, rapport_ia = ? WHERE id = ?')
                ->execute(['ok', round($note, 2), $aVerifier, $rapport, $copieId]);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $pdo->prepare('UPDATE examen_copies SET etat_ia = ?, ia_maj = NOW(), erreur_ia = ? WHERE id = ?')
                ->execute(['erreur', mb_substr($e->getMessage(), 0, 250), $copieId]);
            return false;
        }
    });
}

// ---------- Transfert des notes dans les bulletins ----------
// Pas de doublon (une seule ligne de cotes par étudiant et par cours) et aucune cote existante n'est écrasée.
function transferer_notes(int $examId): array {
    $pdo = db();
    $e = rows('SELECT e.type_evaluation, e.classe_cours_id, cc.classe_id, cc.max_periode, cc.a_examen
               FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id WHERE e.id = ?', [$examId])[0]
        ?? throw new RuntimeException('Examen introuvable');
    $col = (string)$e['type_evaluation'];
    if (!isset(EXAM_TYPES_EVAL[$col])) throw new RuntimeException('Type d’évaluation invalide');
    $mp = (float)$e['max_periode'];
    if ($col === 'e1' || $col === 'e2') {
        if (!(int)$e['a_examen']) throw new RuntimeException('Ce cours n’a pas de case « Examen » dans le bulletin.');
        $max = 2 * $mp;
    } else {
        $max = $mp;
    }
    $total = exam_total($examId);
    if ($total <= 0) throw new RuntimeException('Le total des points de l’examen est nul.');
    if (one('SELECT COUNT(*) FROM resultats r JOIN etudiants s ON s.id = r.etudiant_id WHERE s.classe_id = ? AND r.publie = 1', [$e['classe_id']]) > 0) {
        throw new RuntimeException('Les résultats de cette classe sont déjà publiés dans les bulletins : retirez d’abord leur publication (onglet Résultats), puis validez l’examen.');
    }
    $ok = 0; $deja = 0; $conflits = [];
    $pdo->exec('SET @exam_transfer = 1');
    try {
        $copies = rows('SELECT c.id, c.etudiant_id, c.note_finale, s.matricule, s.nom, s.postnom FROM examen_copies c JOIN etudiants s ON s.id = c.etudiant_id
                        WHERE c.examen_id = ? AND c.note_finale IS NOT NULL', [$examId]);
        foreach ($copies as $c) {
            $note = round((float)$c['note_finale'] / $total * $max, 2);
            $row = rows('SELECT id, ' . $col . ' AS v FROM cotes WHERE etudiant_id = ? AND classe_cours_id = ?', [$c['etudiant_id'], $e['classe_cours_id']])[0] ?? null;
            $flag = 1;
            if ($row === null) {
                $pdo->prepare('INSERT INTO cotes(etudiant_id, classe_cours_id, ' . $col . ', saisi_par) VALUES(?,?,?,?)')
                    ->execute([$c['etudiant_id'], $e['classe_cours_id'], $note, $_SESSION['uid'] ?? null]);
                $ok++;
            } elseif ($row['v'] === null) {
                $pdo->prepare('UPDATE cotes SET ' . $col . ' = ?, saisi_par = ? WHERE id = ?')->execute([$note, $_SESSION['uid'] ?? null, $row['id']]);
                $ok++;
            } elseif (abs((float)$row['v'] - $note) < 0.005) {
                $deja++;
            } else {
                $flag = 2;
                $conflits[] = trim($c['matricule'] . ' ' . $c['nom'] . ' ' . ($c['postnom'] ?? '')) . ' (cote existante ' . (float)$row['v'] . ', examen ' . $note . ')';
            }
            $pdo->prepare('UPDATE examen_copies SET transfere = ? WHERE id = ?')->execute([$flag, $c['id']]);
        }
    } finally {
        $pdo->exec('SET @exam_transfer = 0');
    }
    return ['transferees' => $ok, 'deja_presentes' => $deja, 'conflits' => $conflits, 'colonne' => $col, 'maximum' => $max];
}

// ---------- Statistiques (Directeur, ou une seule enseignante/un seul enseignant) ----------
function exam_stats(?int $ens = null): array {
    $w = $ens ? ' AND e.enseignant_id = ' . (int)$ens : '';
    $fin = EXAM_FIN_SQL;
    $seuil = seuil();
    $tot = '(SELECT examen_id, SUM(points) AS total FROM examen_questions GROUP BY examen_id)';
    return [
        'total' => one("SELECT COUNT(*) FROM examens e WHERE e.statut <> 'brouillon'" . $w),
        'brouillons' => one("SELECT COUNT(*) FROM examens e WHERE e.statut = 'brouillon'" . $w),
        'en_attente' => one("SELECT COUNT(*) FROM examens e WHERE e.statut = 'publie' AND $fin > NOW()" . $w),
        'termines' => one("SELECT COUNT(*) FROM examens e WHERE e.statut <> 'brouillon' AND $fin <= NOW()" . $w),
        'copies_corrigees' => one("SELECT COUNT(*) FROM examen_copies c JOIN examens e ON e.id = c.examen_id WHERE c.etat_ia = 'ok'" . $w),
        'copies_en_attente_ia' => one("SELECT COUNT(*) FROM examen_copies c JOIN examens e ON e.id = c.examen_id WHERE c.statut = 'soumise' AND c.etat_ia <> 'ok'" . $w),
        'attente_validation' => one("SELECT COUNT(*) FROM examens e WHERE e.statut IN ('transmis','accepte')" . $w),
        'absents' => one("SELECT COALESCE(SUM(GREATEST(0, (SELECT COUNT(*) FROM etudiants s WHERE s.classe_id = cc.classe_id AND s.archive = 0)
                          - (SELECT COUNT(*) FROM examen_copies k WHERE k.examen_id = e.id))), 0)
                          FROM examens e JOIN classe_cours cc ON cc.id = e.classe_cours_id WHERE e.statut <> 'brouillon' AND $fin <= NOW()" . $w),
        'reussite_par_classe' => rows("SELECT cl.nom AS classe, COUNT(*) AS copies, SUM(CASE WHEN c.note_finale * 100 >= ? * t.total THEN 1 ELSE 0 END) AS reussis
                          FROM examen_copies c JOIN examens e ON e.id = c.examen_id JOIN $tot t ON t.examen_id = e.id
                          JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN classes cl ON cl.id = cc.classe_id
                          WHERE c.note_finale IS NOT NULL" . $w . ' GROUP BY cl.id, cl.nom ORDER BY cl.nom', [$seuil]),
        'moyenne_par_cours' => rows("SELECT co.nom AS cours, COUNT(*) AS copies, ROUND(AVG(c.note_finale / t.total * 20), 2) AS moyenne
                          FROM examen_copies c JOIN examens e ON e.id = c.examen_id JOIN $tot t ON t.examen_id = e.id
                          JOIN classe_cours cc ON cc.id = e.classe_cours_id JOIN cours co ON co.id = cc.cours_id
                          WHERE c.note_finale IS NOT NULL" . $w . ' GROUP BY co.id, co.nom ORDER BY co.nom'),
        'seuil' => $seuil,
    ];
}
