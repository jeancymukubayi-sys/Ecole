<?php
declare(strict_types=1);
require_once __DIR__ . '/calc.php';
require_once __DIR__ . '/helpers.php';

// Etat des inscriptions : dates et nombre maximum
function insc_state(): array {
    $deb = param('inscription_debut', '');
    $fin = param('inscription_fin', '');
    $max = (int)param('inscription_max', '0');
    $total = one('SELECT COUNT(*) FROM inscriptions WHERE statut <> ?', ['rejete']);
    $today = date('Y-m-d');
    $ouverte = true;
    $raison = '';
    if ($deb !== '' && $today < $deb) {
        $ouverte = false;
        $raison = 'Les inscriptions ouvriront le ' . date('d/m/Y', strtotime($deb)) . '.';
    } elseif ($fin !== '' && $today > $fin) {
        $ouverte = false;
        $raison = 'Les inscriptions sont closes depuis le ' . date('d/m/Y', strtotime($fin)) . '.';
    } elseif ($max > 0 && $total >= $max) {
        $ouverte = false;
        $raison = 'Le nombre maximum d’inscriptions est atteint.';
    }
    return ['ouverte' => $ouverte, 'raison' => $raison, 'debut' => $deb, 'fin' => $fin, 'max' => $max,
            'total' => $total, 'restantes' => $max > 0 ? max(0, $max - $total) : null];
}

// Paiement des resultats
function paiement_actif(): bool { return param('paiement_actif', '1') === '1'; }
function paiement_info(): array {
    return ['actif' => paiement_actif(), 'montant' => (int)param('paiement_montant', '1000'),
            'devise' => param('paiement_devise', 'FC'), 'mode' => param('paiement_mode', 'manuel'),
            'numeros' => ['orange' => param('num_orange', ''), 'africell' => param('num_africell', '')]];
}
function a_paye(int $etudiantId): bool {
    if (!paiement_actif()) return true;
    return one('SELECT COUNT(*) FROM paiements WHERE etudiant_id = ? AND statut = ?', [$etudiantId, 'confirme']) > 0;
}

// Rapport : eleves dont les resultats sont publies, avec paiement et consultation
function rapport_rows(int $classeId = 0): array {
    $sql = 'SELECT e.id, e.matricule, e.nom, e.postnom, e.prenom, c.nom AS classe,
        (SELECT COUNT(*) FROM paiements p WHERE p.etudiant_id = e.id AND p.statut = ?) AS paye,
        (SELECT COUNT(*) FROM consultations k WHERE k.etudiant_id = e.id) AS nb,
        (SELECT MIN(k.consulte_le) FROM consultations k WHERE k.etudiant_id = e.id) AS premiere,
        (SELECT MAX(k.consulte_le) FROM consultations k WHERE k.etudiant_id = e.id) AS derniere
        FROM etudiants e JOIN resultats r ON r.etudiant_id = e.id AND r.publie = 1
        JOIN classes c ON c.id = e.classe_id WHERE e.archive = 0';
    $p = ['confirme'];
    if ($classeId > 0) { $sql .= ' AND e.classe_id = ?'; $p[] = $classeId; }
    $out = [];
    foreach (rows($sql . ' ORDER BY c.nom, e.nom, e.postnom', $p) as $r) {
        $r['paye'] = ((int)$r['paye']) > 0;
        $r['consulte'] = ((int)$r['nb']) > 0;
        $out[] = $r;
    }
    return $out;
}
function rapport_filtrer(array $rows, string $f): array {
    $exige = paiement_actif();
    return array_values(array_filter($rows, function ($r) use ($f, $exige) {
        return match ($f) {
            'consulte' => $r['consulte'],
            'non_consulte' => !$r['consulte'],
            'paye' => $r['paye'],
            'non_paye' => $exige && !$r['paye'],
            default => true,
        };
    }));
}

// Reglages d'inscription propres a une classe (cle vide = on reprend les valeurs generales)
function insc_class_cfg(int $cid): array {
    return ['debut' => param('insc_' . $cid . '_debut', ''), 'fin' => param('insc_' . $cid . '_fin', ''),
            'max' => (int)param('insc_' . $cid . '_max', '0')];
}

// Etat des inscriptions pour UNE classe : dates (propres ou generales), places de la classe, plafond de l'ecole
function insc_state_classe(int $cid): array {
    $g = insc_state();
    $c = insc_class_cfg($cid);
    $deb = $c['debut'] !== '' ? $c['debut'] : $g['debut'];
    $fin = $c['fin'] !== '' ? $c['fin'] : $g['fin'];
    $total = one('SELECT COUNT(*) FROM inscriptions WHERE classe_id = ? AND statut <> ?', [$cid, 'rejete']);
    $today = date('Y-m-d');
    $ouverte = true;
    $raison = '';
    if ($deb !== '' && $today < $deb) {
        $ouverte = false;
        $raison = 'Ouverture le ' . date('d/m/Y', strtotime($deb)) . '.';
    } elseif ($fin !== '' && $today > $fin) {
        $ouverte = false;
        $raison = 'Clôturées depuis le ' . date('d/m/Y', strtotime($fin)) . '.';
    } elseif ($c['max'] > 0 && $total >= $c['max']) {
        $ouverte = false;
        $raison = 'Classe complète.';
    } elseif ($g['max'] > 0 && $g['total'] >= $g['max']) {
        $ouverte = false;
        $raison = 'Nombre maximum d’inscriptions de l’école atteint.';
    }
    return ['ouverte' => $ouverte, 'raison' => $raison, 'debut' => $deb, 'fin' => $fin, 'max' => $c['max'],
            'total' => $total, 'restantes' => $c['max'] > 0 ? max(0, $c['max'] - $total) : null];
}
