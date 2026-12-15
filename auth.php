<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$in = input();
$action = $_GET['action'] ?? ($in['action'] ?? '');

function nom_etudiant(array $e): string {
    return trim($e['nom'] . ' ' . ($e['postnom'] ?? '') . ' ' . ($e['prenom'] ?? ''));
}

if ($action === 'me') {
    if (!empty($_SESSION['uid'])) {
        json_out(['ok' => true, 'role' => $_SESSION['role'], 'nom' => $_SESSION['nom'], 'csrf' => $_SESSION['csrf']]);
    }
    if (($_SESSION['role'] ?? '') === 'etudiant' && !empty($_SESSION['eid'])) {
        json_out(['ok' => true, 'role' => 'etudiant', 'nom' => $_SESSION['nom'], 'csrf' => $_SESSION['csrf'], 'a_changer' => !empty($_SESSION['a_changer'])]);
    }
    json_out(['ok' => false]);
}
if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    json_out(['ok' => true]);
}
if ($action === 'login') {
    $role = (string)($in['role'] ?? '');
    $user = trim((string)($in['username'] ?? ''));
    $kU = 'login|' . client_ip() . '|' . strtolower($user);
    $kI = 'loginip|' . client_ip();
    if (($_SESSION['lock'] ?? 0) > time() || throttle_blocked($kU, 8) || throttle_blocked($kI, 40)) {
        fail('Trop de tentatives. Réessayez dans quelques minutes.', 429);
    }
    $bad = function () use ($kU, $kI): never {
        $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
        if ($_SESSION['fails'] >= 5) { $_SESSION['lock'] = time() + 300; $_SESSION['fails'] = 0; }
        throttle_hit($kU);
        throttle_hit($kI);
        fail('Identifiants incorrects ou accès non autorisé pour cet espace.', 401);
    };

    if ($role === 'etudiant') {
        // Un étudiant se connecte avec son matricule et le mot de passe remis par la Direction
        $s = db()->prepare('SELECT id, nom, postnom, prenom, password_hash, mdp_a_changer FROM etudiants WHERE matricule = ? AND archive = 0');
        $s->execute([$user]);
        $e = $s->fetch();
        if (!$e || empty($e['password_hash']) || !password_verify((string)($in['password'] ?? ''), (string)$e['password_hash'])) $bad();
        session_regenerate_id(true);
        $_SESSION = ['role' => 'etudiant', 'eid' => (int)$e['id'], 'nom' => nom_etudiant($e), 'csrf' => bin2hex(random_bytes(32)), 'a_changer' => (int)$e['mdp_a_changer'] === 1];
        throttle_clear($kU);
        log_action('connexion', 'etudiant', (int)$e['id']);
        json_out(['ok' => true, 'role' => 'etudiant', 'nom' => $_SESSION['nom'], 'csrf' => $_SESSION['csrf'], 'a_changer' => $_SESSION['a_changer']]);
    }

    $s = db()->prepare('SELECT * FROM utilisateurs WHERE username = ? AND actif = 1');
    $s->execute([$user]);
    $u = $s->fetch();
    if (!$u || !password_verify((string)($in['password'] ?? ''), $u['password_hash']) || $u['role'] !== $role) $bad();
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id'], 'role' => $u['role'], 'nom' => $u['nom_complet'], 'csrf' => bin2hex(random_bytes(32))];
    throttle_clear($kU);
    log_action('connexion', 'utilisateur', (int)$u['id']);
    json_out(['ok' => true, 'role' => $u['role'], 'nom' => $u['nom_complet'], 'csrf' => $_SESSION['csrf']]);
}
if ($action === 'password') {
    $estEtu = ($_SESSION['role'] ?? '') === 'etudiant' && !empty($_SESSION['eid']);
    if (empty($_SESSION['uid']) && !$estEtu) fail('Non connecté', 401);
    check_csrf();
    $old = (string)($in['old'] ?? '');
    $new = (string)($in['new'] ?? '');
    if (strlen($new) < 8) fail('Le nouveau mot de passe doit contenir au moins 8 caractères.');
    $table = $estEtu ? 'etudiants' : 'utilisateurs';
    $id = $estEtu ? (int)$_SESSION['eid'] : (int)$_SESSION['uid'];
    $s = db()->prepare('SELECT password_hash FROM ' . $table . ' WHERE id = ?');
    $s->execute([$id]);
    $h = $s->fetchColumn();
    if (!$h || !password_verify($old, (string)$h)) fail('Mot de passe actuel incorrect.', 403);
    if ($estEtu) {
        db()->prepare('UPDATE etudiants SET password_hash = ?, mdp_a_changer = 0 WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
        $_SESSION['a_changer'] = false;
    } else {
        db()->prepare('UPDATE utilisateurs SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
    }
    log_action('mot_de_passe', $estEtu ? 'etudiant' : 'utilisateur', $id);
    json_out(['ok' => true]);
}
fail('Action inconnue');
