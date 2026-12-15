<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/helpers.php';
$in=input(); $action=$in['action'] ?? $_GET['action'] ?? '';
function face_encrypt(array $v): string {
  $key=hash('sha256',FACE_ENCRYPTION_KEY,true); $nonce=random_bytes(12); $tag='';
  $cipher=openssl_encrypt(json_encode($v), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
  if($cipher===false) fail('Chiffrement du profil facial impossible.',500);
  return 'enc:v1:'.base64_encode($nonce.$tag.$cipher);
}
function face_decrypt(string $v): array {
  if(!str_starts_with($v,'enc:v1:')) fail('Ancien profil facial non chiffré. Réenregistrez le visage.',409);
  $raw=base64_decode(substr($v,7),true); if($raw===false || strlen($raw)<29) fail('Profil facial illisible.',500);
  $nonce=substr($raw,0,12); $tag=substr($raw,12,16); $cipher=substr($raw,28);
  $plain=openssl_decrypt($cipher,'aes-256-gcm',hash('sha256',FACE_ENCRYPTION_KEY,true),OPENSSL_RAW_DATA,$nonce,$tag);
  $arr=$plain===false?null:json_decode($plain,true); if(!is_array($arr)) fail('Impossible de déchiffrer le profil facial. Vérifiez APP_FACE_ENCRYPTION_KEY.',500); return $arr;
}
function face_descriptor($v): array {
  if (!is_array($v) || count($v)!==128) fail('Données faciales invalides.');
  $out=[]; foreach($v as $x){ if(!is_numeric($x) || !is_finite((float)$x)) fail('Données faciales invalides.'); $out[]=(float)$x; }
  return $out;
}
if ($action==='enrol') {
  require_role('directeur');
  if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail('Jeton de sécurité invalide.',403);
  $mat=strtoupper(trim((string)($in['matricule'] ?? '')));
  if (empty($in['consent_parent'])) fail('L’accord du parent ou tuteur est obligatoire pour enregistrer le visage.');
  $desc=face_descriptor($in['descriptor'] ?? null);
  $e=rows('SELECT id FROM etudiants WHERE UPPER(matricule)=? AND archive=0',[$mat])[0] ?? fail('Élève introuvable.',404);
  $photo=(string)($in['photo'] ?? '');
  if (!preg_match('#^data:image/jpeg;base64,#',$photo)) fail('Photo JPEG invalide.');
  $bin=base64_decode(substr($photo,strpos($photo,',')+1),true);
  if ($bin===false || strlen($bin)>3*1024*1024) fail('Photo trop volumineuse ou invalide.');
  $dir=dirname(__DIR__).'/uploads/student_faces'; if(!is_dir($dir) && !mkdir($dir,0750,true)) fail('Dossier photo inaccessible.',500);
  if(!file_exists($dir.'/.htaccess')) file_put_contents($dir.'/.htaccess',"Options -Indexes\nRequire all denied\n");
  $filename='student_'.(int)$e['id'].'_'.bin2hex(random_bytes(6)).'.jpg';
  if(file_put_contents($dir.'/'.$filename,$bin,LOCK_EX)===false) fail('Impossible de sauvegarder la photo.',500);
  $old=rows('SELECT photo_visage FROM etudiants WHERE id=?',[(int)$e['id']])[0]['photo_visage'] ?? null;
  db()->prepare('UPDATE etudiants SET photo_visage=?,face_descriptor=?,face_consent=1,face_consent_le=NOW() WHERE id=?')->execute(['uploads/student_faces/'.$filename,face_encrypt($desc),(int)$e['id']]);
  if($old && str_starts_with($old,'uploads/student_faces/')) { $oldPath=dirname(__DIR__).'/'.$old; if(is_file($oldPath)) @unlink($oldPath); }
  log_action('enrolement_visage','etudiant',(int)$e['id']); json_out(['ok'=>true]);
}
if ($action==='verify') {
  $mat=strtoupper(trim((string)($in['matricule'] ?? ''))); $desc=face_descriptor($in['descriptor'] ?? null);
  if(!rate_limit_allow('face_verify', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown').'|'.$mat, 5,600,900)) fail('Trop de tentatives. Réessayez plus tard.',429);
  $e=rows('SELECT id,face_descriptor,face_consent FROM etudiants WHERE UPPER(matricule)=? AND archive=0',[$mat])[0] ?? fail('Vérification impossible.',401);
  if(!(int)$e['face_consent'] || !$e['face_descriptor']) fail('Aucun visage enregistré pour ce matricule. Utilisez la méthode classique.',403);
  $saved=face_decrypt((string)$e['face_descriptor']); if(!is_array($saved)||count($saved)!==128) fail('Profil facial invalide. Contactez la Direction.',500);
  $sum=0.0; for($i=0;$i<128;$i++){ $d=$desc[$i]-(float)$saved[$i]; $sum += $d*$d; }
  $distance=sqrt($sum);
  // Seuil de similarité indicatif; pas de détection du vivant intégrée.
  if($distance>0.48) fail('Visage non reconnu. Réessayez ou utilisez votre matricule.',401);
  $_SESSION['student_face_id']=(int)$e['id']; $_SESSION['student_face_at']=time();
  json_out(['ok'=>true,'verified'=>true,'message'=>'Visage reconnu.']);
}
if ($action==='revoke') {
  require_role('directeur'); if(!hash_equals($_SESSION['csrf'] ?? '',$_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail('Jeton de sécurité invalide.',403);
  $mat=strtoupper(trim((string)($in['matricule'] ?? '')));
  $e=rows('SELECT id,photo_visage FROM etudiants WHERE UPPER(matricule)=?',[$mat])[0] ?? fail('Élève introuvable.',404);
  db()->prepare('UPDATE etudiants SET photo_visage=NULL,face_descriptor=NULL,face_consent=0,face_consent_le=NULL WHERE id=?')->execute([(int)$e['id']]);
  if($e['photo_visage'] && str_starts_with($e['photo_visage'],'uploads/student_faces/')) { $f=dirname(__DIR__).'/'.$e['photo_visage']; if(is_file($f)) @unlink($f); }
  log_action('retrait_visage','etudiant',(int)$e['id']); json_out(['ok'=>true]);
}
fail('Action inconnue.');
