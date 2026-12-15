<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/modules.php';
require_once __DIR__ . '/../includes/mailer.php';
$in = input();
$action = $_GET['action'] ?? ($in['action'] ?? '');

if ($action === 'info') {
    $classes = rows('SELECT id, nom, option_id FROM classes WHERE archive = 0 ORDER BY nom');
    $anyOpen = false;
    foreach ($classes as &$c) {
        $e = insc_state_classe((int)$c['id']);
        $c['ouverte'] = $e['ouverte'];
        $c['raison'] = $e['raison'];
        $c['restantes'] = $e['restantes'];
        if ($e['ouverte']) $anyOpen = true;
    }
    unset($c);
    $g = insc_state();
    json_out(['ok' => true,
        'etat' => ['ouverte' => $anyOpen, 'fin' => '', 'restantes' => null,
                   'raison' => $anyOpen ? '' : ($g['raison'] !== '' ? $g['raison'] : 'Aucune classe n’est ouverte aux inscriptions pour le moment.')],
        'options' => rows('SELECT DISTINCT o.id, o.nom FROM options o JOIN classes c ON c.option_id = o.id WHERE c.archive = 0 ORDER BY o.nom'),
        'classes' => $classes]);
}

if ($action === 'soumettre') {
    // Piege anti-robot : ce champ doit rester vide
    if (trim((string)($in['site_web'] ?? '')) !== '') json_out(['ok' => true, 'data' => ['id' => 0]]);
    $now = time();
    $hist = array_values(array_filter($_SESSION['insc_t'] ?? [], fn($t) => $t > $now - 3600));
    if (count($hist) >= 5) fail('Trop d’inscriptions envoyées depuis cet appareil. Réessayez plus tard.', 429);

    $labels = ['nom' => 'Nom', 'postnom' => 'Post-nom', 'prenom' => 'Prénom', 'nationalite' => 'Nationalité',
               'province_origine' => 'Province d’origine', 'ville_natale' => 'Ville natale', 'nom_pere' => 'Nom du père',
               'nom_mere' => 'Nom de la mère', 'telephone' => 'Téléphone', 'email' => 'Email'];
    $v = [];
    foreach ($labels as $k => $lab) {
        $x = trim((string)($in[$k] ?? ''));
        if ($x === '') fail('Champ obligatoire manquant : ' . $lab);
        if (strlen($x) > 150) fail('Texte trop long : ' . $lab);
        $v[$k] = $x;
    }
    $v['email'] = strtolower($v['email']);
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) fail('Adresse email invalide.');
    $tel = preg_replace('/[^0-9+]/', '', $v['telephone']);
    if (strlen($tel) < 9 || strlen($tel) > 15) fail('Numéro de téléphone invalide.');
    $v['telephone'] = $tel;
    $sexe = (string)($in['sexe'] ?? '');
    if (!in_array($sexe, ['M', 'F'], true)) fail('Choisissez le sexe.');
    $act = trim((string)($in['activite_hors_scolaire'] ?? ''));
    if (strlen($act) > 200) fail('Activité hors scolaire : texte trop long.');

    $classeId = (int)($in['classe_id'] ?? 0);
    $optId = (int)($in['option_id'] ?? 0);
    $cl = rows('SELECT id, nom, option_id FROM classes WHERE id = ? AND archive = 0', [$classeId])[0] ?? fail('Choisissez une classe.');
    if ((int)$cl['option_id'] !== $optId) fail('La classe choisie ne correspond pas à l’option.');
    $es = insc_state_classe((int)$cl['id']);
    if (!$es['ouverte']) fail('Inscriptions fermées pour cette classe. ' . $es['raison']);

    if (one('SELECT COUNT(*) FROM inscriptions WHERE statut <> ? AND nom = ? AND postnom = ? AND prenom = ?', ['rejete', $v['nom'], $v['postnom'], $v['prenom']])) {
        fail('Une inscription existe déjà au nom de cette personne.');
    }
    try {
        db()->prepare('INSERT INTO inscriptions(nom, postnom, prenom, sexe, option_id, classe_id, nationalite, province_origine, ville_natale, nom_pere, nom_mere, activite_hors_scolaire, telephone, email) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$v['nom'], $v['postnom'], $v['prenom'], $sexe, $optId, $classeId, $v['nationalite'], $v['province_origine'], $v['ville_natale'], $v['nom_pere'], $v['nom_mere'], $act !== '' ? $act : null, $v['telephone'], $v['email']]);
    } catch (PDOException $e) {
        fail('Enregistrement impossible. Réessayez.');
    }
    $id = (int)db()->lastInsertId();
    $hist[] = $now;
    $_SESSION['insc_t'] = $hist;
    log_action('inscription', 'inscription', $id);
    // On repond tout de suite au candidat, puis on envoie l'accuse de reception en arriere-plan
    $payload = json_encode(['ok' => true, 'data' => ['id' => $id]], JSON_UNESCAPED_UNICODE);
    session_write_close();
    ignore_user_abort(true);
    set_time_limit(60);
    header('Content-Length: ' . strlen($payload));
    header('Connection: close');
    echo $payload;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) ob_end_flush();
        flush();
    }
    [$sub, $msg] = mail_inscription($v + ['id' => $id, 'classe' => $cl['nom']], 'recu');
    send_mail($v['email'], $sub, $msg, $id);
    exit;
}
fail('Action inconnue');
