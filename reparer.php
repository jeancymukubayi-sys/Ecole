<?php
declare(strict_types=1);
// Page de réparation / diagnostic de la base de données.
// Ouvrez http://localhost/ecole/reparer.php : elle (re)crée les tables et colonnes manquantes puis affiche le résultat.
// Accès : uniquement depuis l'ordinateur du serveur (localhost) ou connecté comme Directeur.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/config/db.php';

$local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (!$local) {
    session_start();
    if (($_SESSION['role'] ?? '') !== 'directeur') { http_response_code(403); exit('Accès réservé au Directeur (ou à l’ordinateur du serveur).'); }
}
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$erreurConnexion = null; $rapport = null; $tables = [];
try {
    $pdo = db();   // crée la base si besoin et lance la migration normale
    $rapport = migrate_si_besoin($pdo, true) ?? ['tables_creees' => [], 'colonnes_ajoutees' => [], 'erreurs' => ['Une autre réparation était déjà en cours : actualisez la page.'], 'avertissements' => []];
    foreach (array_keys(migrate_tables()) as $t) $tables[$t] = migrate_table_exists($pdo, $t);
} catch (Throwable $e) {
    $erreurConnexion = $e->getMessage();
}
$ok = $rapport && !$rapport['erreurs'];
?><!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Réparation de la base de données</title>
<style>
body{font:15px/1.6 system-ui,Segoe UI,sans-serif;background:#f6f7fb;color:#111827;margin:0;padding:24px}
main{max-width:760px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:24px}
h1{font-size:20px;margin:0 0 14px}.ok{background:#d1fae5;color:#065f46}.ko{background:#fee2e2;color:#991b1b}.warn{background:#fef3c7;color:#92400e}
.b{padding:12px 14px;border-radius:10px;margin:10px 0;font-weight:600}ul{margin:6px 0 14px;padding-left:20px}code{background:#f3f4f6;padding:1px 5px;border-radius:4px;word-break:break-word}
.t{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:4px 14px;font-size:13.5px}
</style></head><body><main>
<h1>Réparation de la base de données</h1>
<?php if ($erreurConnexion !== null): ?>
  <div class="b ko">Connexion à MySQL impossible.</div>
  <p>Vérifiez que MySQL est démarré (XAMPP) et que <code>config/db.php</code> contient le bon nom d’utilisateur et mot de passe.</p>
  <p><code><?= h($erreurConnexion) ?></code></p>
<?php else: ?>
  <div class="b <?= $ok ? 'ok' : 'ko' ?>"><?= $ok ? 'Base de données complète et à jour.' : 'La réparation a rencontré des erreurs.' ?></div>
  <?php if ($rapport['tables_creees']): ?><p>Tables créées :</p><ul><?php foreach ($rapport['tables_creees'] as $x): ?><li><?= h($x) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($rapport['colonnes_ajoutees']): ?><p>Colonnes ajoutées :</p><ul><?php foreach ($rapport['colonnes_ajoutees'] as $x): ?><li><?= h($x) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if (!$rapport['tables_creees'] && !$rapport['colonnes_ajoutees'] && $ok): ?><p>Rien à réparer : toutes les tables et colonnes existent.</p><?php endif; ?>
  <?php if ($rapport['erreurs']): ?><div class="b ko">Erreurs</div><ul><?php foreach ($rapport['erreurs'] as $x): ?><li><code><?= h($x) ?></code></li><?php endforeach; ?></ul>
    <p>Envoyez-moi ce texte exact pour que je corrige. Cause fréquente : le compte MySQL n’a pas le droit de créer des tables (utilisez <code>root</code> sous XAMPP).</p><?php endif; ?>
  <?php if ($rapport['avertissements']): ?><div class="b warn">Avertissements (sans gravité)</div><ul><?php foreach ($rapport['avertissements'] as $x): ?><li><code><?= h($x) ?></code></li><?php endforeach; ?></ul>
    <p>Les « verrous » sont des protections supplémentaires de la base. L’application fonctionne sans eux (les mêmes règles sont contrôlées par le programme).</p><?php endif; ?>
  <p><b>État des tables</b></p>
  <div class="t"><?php foreach ($tables as $n => $e): ?><div><?= $e ? '✔' : '✘' ?> <?= h($n) ?></div><?php endforeach; ?></div>
<?php endif; ?>
<p style="margin-top:18px"><a href="index.html">Retour au site</a></p>
</main></body></html>
