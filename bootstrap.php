<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true,
    'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']),
]);
ini_set('session.gc_maxlifetime', '28800');   // 8 heures sans activite
session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
ini_set('display_errors', '0');   // un avertissement PHP ne doit jamais s'afficher au milieu d'une réponse JSON

// Toute erreur non prévue devient une réponse JSON lisible (au lieu d'une page blanche ou d'un « Réponse invalide »)
set_exception_handler(function (Throwable $e): void {
    error_log('[ecole] ' . get_class($e) . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    $msg = 'Erreur du serveur. Réessayez ou contactez l’administrateur.';
    if ($e instanceof PDOException) {
        $c = (string)$e->getCode();
        if ($c === '42S02' || $c === '42S22') {
            // Structure de la base incomplète : on tente une réparation automatique immédiate, puis on demande de réessayer
            $rapport = null;
            try {
                require_once __DIR__ . '/migrate.php';
                $rapport = migrate_si_besoin(db(), true);
            } catch (Throwable $e2) {
                error_log('[ecole] réparation impossible : ' . $e2->getMessage());
            }
            if ($rapport !== null && !$rapport['erreurs']) {
                $msg = 'La base de données vient d’être réparée automatiquement. Actualisez la page (F5) et recommencez.';
            } else {
                $msg = 'La structure de la base de données est incomplète et la réparation automatique n’a pas abouti. Ouvrez reparer.php dans votre navigateur pour voir la cause.';
                if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', (string)($_SERVER['HTTP_HOST'] ?? ''))) {
                    $msg .= ' [Détail : ' . mb_substr($rapport ? implode(' | ', $rapport['erreurs']) : $e->getMessage(), 0, 300) . ']';
                }
            }
        } elseif ($c === '45000' && preg_match('/\b1644\s+(.+)$/s', $e->getMessage(), $m)) {
            $msg = trim($m[1]);   // message d'un verrou de la base (ex. « Cotes verrouillees »)
        }
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    }
});

function json_out(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(string $msg, int $code = 400): never {
    json_out(['ok' => false, 'error' => $msg], $code);
}
function input(): array {
    static $d = null;
    if ($d === null) {
        $d = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
    }
    return $d;
}
function check_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals($_SESSION['csrf'] ?? '', $t)) {
            fail('Jeton de sécurité invalide', 403);
        }
    }
}
function require_role(string $role): void {
    if (empty($_SESSION['uid']) || ($_SESSION['role'] ?? '') !== $role) {
        fail('Accès refusé', 403);
    }
    // Un compte désactivé perd l'accès immédiatement, même s'il est déjà connecté
    $s = db()->prepare('SELECT actif FROM utilisateurs WHERE id = ?');
    $s->execute([$_SESSION['uid']]);
    if ((int)$s->fetchColumn() !== 1) {
        $_SESSION = [];
        fail('Accès refusé', 403);
    }
    check_csrf();
}
// Espace étudiant : retourne l'identifiant de l'étudiant connecté
function require_student(): int {
    if (($_SESSION['role'] ?? '') !== 'etudiant' || empty($_SESSION['eid'])) {
        fail('Accès refusé', 403);
    }
    $s = db()->prepare('SELECT archive FROM etudiants WHERE id = ?');
    $s->execute([$_SESSION['eid']]);
    $a = $s->fetchColumn();
    if ($a === false || (int)$a !== 0) {
        $_SESSION = [];
        fail('Accès refusé', 403);
    }
    check_csrf();
    return (int)$_SESSION['eid'];
}
// Exécute $fn avec un autre rôle MySQL (ex. « ia » pour la correction automatique), puis rétablit le rôle de la session
function with_role(string $role, callable $fn) {
    $pdo = db();
    $old = (string)($_SESSION['role'] ?? '');
    $pdo->exec('SET @app_role = ' . $pdo->quote($role));
    try {
        return $fn();
    } finally {
        $pdo->exec('SET @app_role = ' . $pdo->quote($old));
    }
}
function log_action(string $action, string $entite, ?int $id = null, string $details = ''): void {
    db()->prepare('INSERT INTO historique(utilisateur_id, action, entite, entite_id, details) VALUES(?,?,?,?,?)')
        ->execute([$_SESSION['uid'] ?? null, $action, $entite, $id, $details]);
}

// ---- Anti force brute : par adresse IP et par identifiant (table tentatives_connexion) ----
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function throttle_blocked(string $key, int $max = 8, int $secs = 600): bool {
    try {
        $s = db()->prepare('SELECT COUNT(*) FROM tentatives_connexion WHERE cle = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)');
        $s->execute([$key, $secs]);
        return (int)$s->fetchColumn() >= $max;
    } catch (Throwable $e) {
        return false;   // table absente (mise à jour V6 non importée) : on se rabat sur le verrou de session
    }
}
function throttle_hit(string $key): void {
    try {
        db()->prepare('INSERT INTO tentatives_connexion(cle) VALUES(?)')->execute([$key]);
        if (random_int(1, 40) === 1) db()->exec('DELETE FROM tentatives_connexion WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    } catch (Throwable $e) { /* ignoré */ }
}
function throttle_clear(string $key): void {
    try { db()->prepare('DELETE FROM tentatives_connexion WHERE cle = ?')->execute([$key]); } catch (Throwable $e) { /* ignoré */ }
}
