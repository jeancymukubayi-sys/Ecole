<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('directeur');
$mat=strtoupper(trim((string)($_GET['matricule'] ?? '')));
$s=db()->prepare('SELECT photo_visage FROM etudiants WHERE UPPER(matricule)=? AND archive=0');
$s->execute([$mat]); $rel=$s->fetchColumn();
if (!$rel || !str_starts_with((string)$rel,'uploads/student_faces/')) { http_response_code(404); exit; }
$base=realpath(__DIR__.'/../uploads/student_faces'); $file=realpath(__DIR__.'/../'.(string)$rel);
if (!$base || !$file || !str_starts_with($file,$base.DIRECTORY_SEPARATOR) || !is_file($file)) { http_response_code(404); exit; }
header('Content-Type: image/jpeg'); header('Content-Length: '.filesize($file)); header('Cache-Control: no-store, private'); readfile($file); exit;
