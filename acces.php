<?php
require __DIR__ . '/config/db.php';
$mdp = 'Lumbama2026';   // le mot de passe que vous voulez (8 caracteres minimum)
try {
    $pdo = db();
    $q = $pdo->prepare('SELECT id FROM utilisateurs WHERE username = ?');
    $q->execute(['admin']);
    $id = $q->fetchColumn();
    $hash = password_hash($mdp, PASSWORD_DEFAULT);
    if ($id) {
        $pdo->prepare('UPDATE utilisateurs SET password_hash = ?, role = ?, actif = 1 WHERE id = ?')->execute([$hash, 'directeur', $id]);
        echo 'Compte admin mis a jour.<br>';
    } else {
        $pdo->prepare('INSERT INTO utilisateurs(username, password_hash, nom_complet, role) VALUES(?,?,?,?)')->execute(['admin', $hash, 'Directeur', 'directeur']);
        echo 'Compte admin cree.<br>';
    }
    $h = $pdo->query("SELECT password_hash FROM utilisateurs WHERE username = 'admin'")->fetchColumn();
    echo password_verify($mdp, $h) ? 'Verification OK. Mot de passe : ' . htmlspecialchars($mdp) : 'ERREUR de verification';
    echo '<hr>Comptes existants :<br>';
    foreach ($pdo->query('SELECT username, role, actif FROM utilisateurs') as $r) {
        echo htmlspecialchars($r['username']) . ' | ' . $r['role'] . ' | actif=' . $r['actif'] . '<br>';
    }
} catch (Throwable $e) {
    echo 'ERREUR : ' . htmlspecialchars($e->getMessage());
}