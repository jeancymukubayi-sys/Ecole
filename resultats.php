<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/calc.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/modules.php';

$in = input();
$action = (string)($in['action'] ?? 'consulter');

if (($_SESSION['lock'] ?? 0) > time()) fail('Trop de tentatives. Patientez quelques minutes.', 429);
$m = trim((string)($in['matricule'] ?? ''));
if (strlen($m) < 3 || strlen($m) > 30) fail('Matricule invalide.');

$s = db()->prepare('SELECT e.id FROM etudiants e JOIN resultats r ON r.etudiant_id = e.id WHERE e.matricule = ? AND r.publie = 1 AND e.archive = 0');
$s->execute([$m]);
$id = $s->fetchColumn();
if (!$id) {
    $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
    if ($_SESSION['fails'] >= 10) { $_SESSION['lock'] = time() + 300; $_SESSION['fails'] = 0; }
    fail('Aucun résultat publié pour ce matricule.', 404);
}
$eid = (int)$id;
$info = paiement_info();

// ---- Enregistrement d'un paiement Mobile Money ----
if ($action === 'payer') {
    if (!$info['actif']) fail('Aucun paiement n’est demandé.');
    if (a_paye($eid)) json_out(['ok' => true, 'statut' => 'confirme']);
    $op = (string)($in['operateur'] ?? '');
    if (!isset($info['numeros'][$op])) fail('Choisissez Orange Money ou Africell Money.');
    $tel = preg_replace('/[^0-9+]/', '', (string)($in['telephone'] ?? ''));
    if (strlen($tel) < 9 || strlen($tel) > 15) fail('Numéro de téléphone invalide.');
    $ref = strtoupper(trim((string)($in['reference'] ?? '')));
    if (strlen($ref) < 6 || strlen($ref) > 40 || !preg_match('/^[A-Z0-9.-]+$/', $ref)) {
        fail('Référence de transaction invalide (lettres et chiffres, 6 caractères minimum).');
    }
    if (one('SELECT COUNT(*) FROM paiements WHERE etudiant_id = ? AND statut = ?', [$eid, 'en_attente']) >= 3) {
        fail('Trop de paiements en attente pour ce matricule. Contactez la Direction.');
    }
    $statut = $info['mode'] === 'auto' ? 'confirme' : 'en_attente';
    try {
        db()->prepare('INSERT INTO paiements(etudiant_id, operateur, telephone_payeur, reference, montant, statut, confirme_le) VALUES(?,?,?,?,?,?,?)')
            ->execute([$eid, $op, $tel, $ref, $info['montant'], $statut, $statut === 'confirme' ? date('Y-m-d H:i:s') : null]);
    } catch (PDOException $e) {
        fail($e->getCode() === '23000' ? 'Cette référence de transaction a déjà été utilisée.' : 'Enregistrement impossible.');
    }
    json_out(['ok' => true, 'statut' => $statut]);
}

// ---- Consultation du bulletin ----
if (!a_paye($eid)) {
    $dern = rows('SELECT statut FROM paiements WHERE etudiant_id = ? ORDER BY id DESC LIMIT 1', [$eid])[0] ?? null;
    unset($info['mode']);
    json_out(['ok' => true, 'paiement_requis' => true, 'paiement' => $info, 'dernier' => $dern]);
}
db()->prepare('INSERT INTO consultations(etudiant_id) VALUES(?)')->execute([$eid]);
$b = bulletin($eid);
$b['ecole'] = ['nom' => param('ecole_nom', ''), 'province' => param('ecole_province', ''), 'ville' => param('ecole_ville', ''),
               'commune' => param('ecole_commune', ''), 'code' => param('ecole_code', '')];
$b['date_pub'] = rows('SELECT date_publication FROM resultats WHERE etudiant_id = ?', [$eid])[0]['date_publication'] ?? null;
json_out(['ok' => true, 'bulletin' => $b]);
