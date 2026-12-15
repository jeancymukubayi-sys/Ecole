<?php
declare(strict_types=1);

function rows(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function one(string $sql, array $p = []): int { $s = db()->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); }
// Le module Examens est-il installé (sql/update_v6_examens.sql importé) ?
function exam_actif(): bool {
    static $r = null;
    if ($r === null) {
        $r = (bool)db()->query("SHOW TABLES LIKE 'examens'")->fetchColumn();
    }
    return $r;
}
function ok($d = null): never { json_out(['ok' => true, 'data' => $d]); }
function txt(string $k, bool $req = true): ?string {
    $v = trim((string)(input()[$k] ?? ''));
    if ($req && $v === '') fail('Champ requis : ' . $k);
    return $v === '' ? null : $v;
}
function set_param(string $cle, string $val): void {
    db()->prepare('INSERT INTO parametres(cle, valeur) VALUES(?,?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)')->execute([$cle, $val]);
}
function date_ok(string $v): bool {
    if ($v === '') return true;
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return $d !== false && $d->format('Y-m-d') === $v;
}
function base_url(): string {
    if (function_exists('param')) {
        $u = rtrim(param('url_publique', ''), '/');
        if ($u !== '') return $u;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/x.php'))), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

// Numero WhatsApp international (RDC : 0812345678 -> 243812345678)
function wa_number(string $tel): string {
    $d = preg_replace('/[^0-9]/', '', $tel);
    if (strpos($d, '00') === 0) $d = substr($d, 2);
    if (strpos($d, '0') === 0) $d = '243' . substr($d, 1);
    return $d;
}

// Repond tout de suite au navigateur, puis laisse le script continuer (ex. envoi d'e-mails sans faire attendre)
function respond_and_continue(array $data, int $limit = 90): void {
    $payload = json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    ignore_user_abort(true);
    set_time_limit($limit);
    header('Content-Length: ' . strlen($payload));
    header('Connection: close');
    echo $payload;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) ob_end_flush();
        flush();
    }
}
