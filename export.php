<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/modules.php';
require_once __DIR__ . '/../includes/xlsx.php';

if (empty($_SESSION['uid']) || ($_SESSION['role'] ?? '') !== 'directeur') fail('Accès refusé', 403);
$type = (string)($_GET['type'] ?? '');
$stNom = ['en_attente' => 'En attente', 'admis' => 'Admis', 'rejete' => 'Rejeté', 'confirme' => 'Confirmé'];
$opNom = ['orange' => 'Orange Money', 'africell' => 'Africell Money'];

if ($type === 'admis' || $type === 'inscriptions') {
    $sql = 'SELECT i.*, c.nom AS classe, o.nom AS opt FROM inscriptions i JOIN classes c ON c.id = i.classe_id JOIN options o ON o.id = i.option_id';
    $p = [];
    if ($type === 'admis') { $sql .= ' WHERE i.statut = ?'; $p[] = 'admis'; }
    $data = [['Dossier', 'Matricule', 'Nom', 'Post-nom', 'Prénom', 'Sexe', 'Option', 'Classe', 'Nationalité', 'Province d’origine', 'Ville natale', 'Nom du père', 'Nom de la mère', 'Activité hors scolaire', 'Téléphone', 'Email', 'Statut', 'Date d’inscription']];
    foreach (rows($sql . ' ORDER BY i.nom, i.postnom', $p) as $r) {
        $data[] = [$r['id'], $r['matricule'] ?? '', $r['nom'], $r['postnom'], $r['prenom'], $r['sexe'], $r['opt'], $r['classe'], $r['nationalite'], $r['province_origine'], $r['ville_natale'], $r['nom_pere'], $r['nom_mere'], $r['activite_hors_scolaire'] ?? '', $r['telephone'], $r['email'], $stNom[$r['statut']] ?? $r['statut'], $r['created_at']];
    }
    xlsx_download(($type === 'admis' ? 'Liste_des_admis_' : 'Inscriptions_') . date('Y-m-d'), $type === 'admis' ? 'Admis' : 'Inscriptions', $data);
}

if ($type === 'rapport') {
    $exige = paiement_actif();
    $lignes = rapport_filtrer(rapport_rows((int)($_GET['classe_id'] ?? 0)), (string)($_GET['filtre'] ?? ''));
    $data = [['Matricule', 'Nom', 'Post-nom', 'Prénom', 'Classe', 'Paiement', 'A consulté ses résultats', 'Nombre de consultations', 'Première consultation', 'Dernière consultation']];
    foreach ($lignes as $r) {
        $data[] = [$r['matricule'], $r['nom'], $r['postnom'] ?? '', $r['prenom'] ?? '', $r['classe'], $exige ? ($r['paye'] ? 'Payé' : 'Non payé') : 'Non requis', $r['consulte'] ? 'Oui' : 'Non', $r['nb'], $r['premiere'] ?? '', $r['derniere'] ?? ''];
    }
    xlsx_download('Rapport_consultations_' . date('Y-m-d'), 'Consultations', $data);
}

if ($type === 'paiements') {
    $data = [['Date', 'Matricule', 'Nom', 'Post-nom', 'Classe', 'Opérateur', 'Téléphone payeur', 'Référence', 'Montant', 'Statut']];
    foreach (rows('SELECT p.*, e.matricule, e.nom, e.postnom, c.nom AS classe FROM paiements p JOIN etudiants e ON e.id = p.etudiant_id JOIN classes c ON c.id = e.classe_id ORDER BY p.id DESC') as $r) {
        $data[] = [$r['created_at'], $r['matricule'], $r['nom'], $r['postnom'] ?? '', $r['classe'], $opNom[$r['operateur']] ?? $r['operateur'], $r['telephone_payeur'], $r['reference'], $r['montant'], $stNom[$r['statut']] ?? $r['statut']];
    }
    xlsx_download('Paiements_' . date('Y-m-d'), 'Paiements', $data);
}
fail('Type d’export inconnu');
