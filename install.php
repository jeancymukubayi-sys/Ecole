<?php
require __DIR__ . '/config/db.php';
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    $n = trim($_POST['nom'] ?? '');
    if ($u === '' || $n === '' || strlen($p) < 8) {
        $msg = 'Champs invalides (mot de passe : 8 caractères minimum).';
    } else {
        $pdo = db();
        $n0 = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE role = ?');
        $n0->execute(['directeur']);
        if ($n0->fetchColumn() > 0) {
            $msg = 'Un Directeur existe déjà. Supprimez install.php.';
        } else {
            $pdo->prepare('INSERT INTO utilisateurs(username, password_hash, nom_complet, role) VALUES(?,?,?,?)')
                ->execute([$u, password_hash($p, PASSWORD_DEFAULT), $n, 'directeur']);
            $msg = 'Directeur créé. SUPPRIMEZ install.php maintenant.';
        }
    }
}
?>
<!doctype html>
<html lang='fr'><head><meta charset='utf-8'><title>Installation</title></head>
<body style='font-family:sans-serif;max-width:360px;margin:8vh auto'>
<h2>Créer le compte Directeur</h2>
<p><?= htmlspecialchars($msg) ?></p>
<form method='post'>
<p><input name='nom' placeholder='Nom complet' required></p>
<p><input name='username' placeholder='Nom d’utilisateur' required></p>
<p><input name='password' type='password' placeholder='Mot de passe (8+)' required></p>
<button>Créer</button>
</form></body></html>
