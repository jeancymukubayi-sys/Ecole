<?php
declare(strict_types=1);
function notifier_directeurs(string $type, string $titre, string $message, ?string $lien = null): void {
    $pdo = db();
    $ids = $pdo->query("SELECT id FROM utilisateurs WHERE role='directeur' AND actif=1")->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) return;
    $st = $pdo->prepare('INSERT INTO notifications(utilisateur_id,type,titre,message,lien) VALUES(?,?,?,?,?)');
    foreach ($ids as $id) $st->execute([(int)$id,$type,$titre,$message,$lien]);
}
