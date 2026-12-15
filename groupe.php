<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/helpers.php';
$in=input(); $action=$_GET['action'] ?? ($in['action'] ?? '');
$mat=strtoupper(trim((string)($in['matricule'] ?? $_GET['matricule'] ?? '')));
if ($action==='rejoindre' || $action==='annonces') {
  if (strlen($mat)<3 || strlen($mat)>30) fail('Saisissez un matricule valide.');
  $ip=(string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
  if (!rate_limit_allow('groupe_ip',$ip,40,600,900) || !rate_limit_allow('groupe_mat',$ip.'|'.$mat,8,600,900)) fail('Trop de tentatives. Réessayez plus tard.',429);
  $e=rows('SELECT e.id,e.matricule,e.classe_id,e.nom,e.postnom,e.prenom,e.face_consent,c.nom AS classe FROM etudiants e JOIN classes c ON c.id=e.classe_id WHERE UPPER(e.matricule)=? AND e.archive=0',[$mat])[0] ?? fail('Matricule non reconnu.',404);
  $g=rows('SELECT id,nom FROM groupes_eleves WHERE classe_id=? AND actif=1',[(int)$e['classe_id']])[0] ?? fail('Aucun groupe disponible pour cette classe.');
  if ($action==='rejoindre') db()->prepare('INSERT IGNORE INTO groupe_membres(groupe_id,etudiant_id) VALUES(?,?)')->execute([(int)$g['id'],(int)$e['id']]);
  $member=one('SELECT COUNT(*) FROM groupe_membres WHERE groupe_id=? AND etudiant_id=?',[(int)$g['id'],(int)$e['id']])>0;
  $verified=(int)($_SESSION['student_face_id'] ?? 0)===(int)$e['id'] && (time()-(int)($_SESSION['student_face_at'] ?? 0))<=900;
  if ($action==='annonces' && !$member) fail('Rejoignez d’abord le groupe avec votre matricule.');
  if ((int)$e['face_consent']===1 && !$verified) json_out(['ok'=>true,'etudiant'=>['nom'=>trim($e['nom'].' '.$e['postnom'].' '.$e['prenom']),'classe'=>$e['classe']],'groupe'=>$g,'membre'=>$member,'face_required'=>true,'annonces'=>[]]);
  $posts=rows('SELECT a.message,a.created_at,u.nom_complet AS auteur FROM groupe_annonces a JOIN utilisateurs u ON u.id=a.auteur_id WHERE a.groupe_id=? ORDER BY a.id DESC LIMIT 100',[(int)$g['id']]);
  json_out(['ok'=>true,'etudiant'=>['nom'=>trim($e['nom'].' '.$e['postnom'].' '.$e['prenom']),'classe'=>$e['classe']],'groupe'=>$g,'membre'=>$member,'face_required'=>false,'annonces'=>$posts]);
}
fail('Action inconnue.');
