<?php
declare(strict_types=1);
// Sauvegarde CLI uniquement. À planifier avec cron (Linux) ou le Planificateur de tâches (Windows).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI uniquement\n"); }
require_once __DIR__ . '/../config/db.php';
$pdo = db();
$dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Impossible de créer le dossier de sauvegarde.');
$base = 'ecole_' . date('Y-m-d_H-i-s') . '.sql';
$path = $dir . DIRECTORY_SEPARATOR . $base;
$gz = function_exists('gzopen');
$outPath = $gz ? $path . '.gz' : $path;
$out = $gz ? gzopen($outPath, 'wb9') : fopen($outPath, 'wb');
if (!$out) throw new RuntimeException('Impossible de créer le fichier de sauvegarde.');
$write = static function(string $s) use ($out, $gz): void { if ($gz) gzwrite($out, $s); else fwrite($out, $s); };
$write("-- Sauvegarde " . DB_NAME . " du " . date('c') . "\nCREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nUSE `" . DB_NAME . "`;\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
$tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
foreach ($tables as $t) {
    $name = (string)$t[0];
    $safe = str_replace('`', '``', $name);
    $create = $pdo->query("SHOW CREATE TABLE `{$safe}`")->fetch(PDO::FETCH_NUM);
    $write("\nDROP TABLE IF EXISTS `{$safe}`;\n" . $create[1] . ";\n");
    $st = $pdo->query("SELECT * FROM `{$safe}`");
    $batch = [];
    while ($row = $st->fetch(PDO::FETCH_NUM)) {
        $values = array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row);
        $batch[] = '(' . implode(',', $values) . ')';
        if (count($batch) >= 150) { $write("INSERT INTO `{$safe}` VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
    }
    if ($batch) $write("INSERT INTO `{$safe}` VALUES\n" . implode(",\n", $batch) . ";\n");
}
foreach ($pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC) as $tr) {
    $trigger = str_replace('`', '``', (string)$tr['Trigger']);
    $create = $pdo->query("SHOW CREATE TRIGGER `{$trigger}`")->fetch(PDO::FETCH_NUM);
    $sql = preg_replace('/DEFINER=`[^`]*`@`[^`]*`\\s*/', '', (string)$create[2]);
    $write("\nDELIMITER $$\nDROP TRIGGER IF EXISTS `{$trigger}`$$\n" . $sql . "$$\nDELIMITER ;\n");
}
$write("\nSET FOREIGN_KEY_CHECKS=1;\n");
if ($gz) gzclose($out); else fclose($out);
// Conserver 14 jours de sauvegardes locales.
foreach (glob($dir . DIRECTORY_SEPARATOR . 'ecole_*.sql*') ?: [] as $old) {
    if (is_file($old) && filemtime($old) < time() - 14 * 86400) @unlink($old);
}
// Nettoyage périodique des compteurs de limitation expirés.
try { $pdo->exec('DELETE FROM security_limits WHERE window_started < DATE_SUB(NOW(), INTERVAL 2 DAY) AND (blocked_until IS NULL OR blocked_until < DATE_SUB(NOW(), INTERVAL 1 DAY))'); } catch (Throwable $e) {}
echo "Sauvegarde créée : {$outPath}\n";
