<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/modules.php';

function mime_text(string $s): string { return '=?UTF-8?B?' . base64_encode($s) . '?='; }

// Reglages e-mail : la base de donnees (onglet Parametres) prime sur config/mail.php
// Fichier des autorites de certification (XAMPP / Windows) pour verifier le certificat de Gmail
function mail_cafile(): ?string {
    $c = ini_get('openssl.cafile');
    if (is_string($c) && $c !== '' && is_file($c)) return $c;
    foreach ([dirname(PHP_BINARY) . '/extras/ssl/cacert.pem', 'C:/xampp/php/extras/ssl/cacert.pem', 'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $f) {
        if (is_file($f)) return $f;
    }
    return null;
}

function mail_cfg(): array {
    $host = param('smtp_host', '');   if ($host === '') $host = MAIL_HOST;
    $host = trim($host);
    $secure = param('smtp_secure', ''); if ($secure === '') $secure = MAIL_SECURE;
    if ($secure === 'none') $secure = '';
    $port = (int)param('smtp_port', ''); if ($port <= 0) $port = MAIL_PORT;
    $user = param('smtp_user', '');   if ($user === '') $user = MAIL_USER;
    $pass = param('smtp_pass', '');   if ($pass === '') $pass = MAIL_PASS;
    $from = param('smtp_from', '');
    if ($from === '') $from = filter_var($user, FILTER_VALIDATE_EMAIL) ? $user : MAIL_FROM;
    $name = param('smtp_from_name', ''); if ($name === '') $name = MAIL_FROM_NAME;
    $user = trim($user);
    // Gmail affiche le mot de passe d'application en groupes de 4 lettres separes par des espaces : on les retire
    if (stripos($host, 'gmail') !== false) $pass = str_replace(' ', '', $pass);
    $v = param('smtp_verify', '');
    $verify = $v !== '' ? $v !== '0' : (defined('MAIL_VERIFY') ? (bool)MAIL_VERIFY : true);
    return ['host' => $host, 'port' => $port, 'secure' => $secure, 'user' => $user, 'pass' => $pass,
            'from' => $from, 'from_name' => $name, 'verify' => $verify];
}

// Explication en francais des erreurs les plus courantes
function mail_hint(string $e): string {
    $l = strtolower($e);
    if (strpos($l, 'introuvable') !== false) {
        return 'Nom du serveur introuvable : vérifiez l’orthographe (smtp.gmail.com, et non smpt) et la connexion Internet.';
    }
    if (strpos($l, '535') !== false || strpos($l, 'authentication') !== false || strpos($l, 'username and password') !== false) {
        return 'Identifiants refusés. Avec Gmail, utilisez un « mot de passe d’application » (validation en 2 étapes obligatoire), pas votre mot de passe habituel.';
    }
    if (strpos($l, 'certificate') !== false || strpos($l, 'ssl operation failed') !== false) {
        return 'Certificat non vérifiable sur cet ordinateur : choisissez « Vérifier le certificat : Non » dans les réglages e-mail.';
    }
    if (strpos($l, 'impossible') !== false || strpos($l, 'timed out') !== false || strpos($l, 'php_network') !== false || strpos($l, 'getaddrinfo') !== false) {
        return 'Pas de connexion à Internet, ou serveur/port incorrect. Vérifiez l’orthographe : smtp.gmail.com (et non smpt), port 465, SSL.';
    }
    if (strpos($l, 'aucun serveur') !== false) {
        return 'Renseignez le serveur d’envoi dans Paramètres > E-mails (l’envoi simple de XAMPP ne fonctionne pas).';
    }
    return '';
}

function smtp_send(array $c, string $to, string $subject, string $body): void {
    // On resout le serveur en IPv4 : evite plusieurs secondes perdues quand Windows essaie d'abord l'IPv6
    $ip = gethostbyname($c['host']);
    if (!filter_var($c['host'], FILTER_VALIDATE_IP) && ($ip === '' || $ip === $c['host'])) {
        throw new RuntimeException('Serveur de messagerie introuvable : « ' . $c['host'] . ' »');
    }
    $addr = ($ip !== '' && $ip !== $c['host']) ? $ip : $c['host'];
    $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $addr . ':' . $c['port'];
    $ssl = ['peer_name' => $c['host'], 'verify_peer' => $c['verify'], 'verify_peer_name' => $c['verify'], 'allow_self_signed' => !$c['verify']];
    $ca = mail_cafile();
    if ($ca !== null) $ssl['cafile'] = $ca;
    $ctx = stream_context_create(['ssl' => $ssl]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException('Connexion au serveur de messagerie impossible (' . trim((string)$errstr) . ')');
    stream_set_timeout($fp, 12);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (string $cmd, string $expect) use ($fp, $read): string {
        fwrite($fp, $cmd . "\r\n");
        $r = $read();
        if (strpos($r, $expect) !== 0) throw new RuntimeException('SMTP ' . trim($r));
        return $r;
    };
    $r = $read();
    if (strpos($r, '220') !== 0) throw new RuntimeException('SMTP ' . trim($r));
    $cmd('EHLO localhost', '250');
    if ($c['secure'] === 'tls') {
        $cmd('STARTTLS', '220');
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('Chiffrement TLS impossible (certificate)');
        }
        $cmd('EHLO localhost', '250');
    }
    if ($c['user'] !== '') {
        $cmd('AUTH LOGIN', '334');
        $cmd(base64_encode($c['user']), '334');
        $cmd(base64_encode($c['pass']), '235');
    }
    $cmd('MAIL FROM:<' . $c['from'] . '>', '250');
    $cmd('RCPT TO:<' . $to . '>', '250');
    $cmd('DATA', '354');
    $msg = 'From: ' . mime_text($c['from_name']) . ' <' . $c['from'] . ">\r\n"
        . 'To: <' . $to . ">\r\n"
        . 'Subject: ' . mime_text($subject) . "\r\n"
        . 'Date: ' . date('r') . "\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($body));
    fwrite($fp, $msg . "\r\n.\r\n");
    $r = $read();
    if (strpos($r, '250') !== 0) throw new RuntimeException('SMTP ' . trim($r));
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
}

// Retourne [envoye (bool), erreur (?string)] et garde une trace dans la table emails
function send_mail(string $to, string $subject, string $body, ?int $inscId = null): array {
    $to = trim(str_replace(["\r", "\n"], '', $to));
    $subject = str_replace(["\r", "\n"], ' ', $subject);
    $err = null;
    $t0 = microtime(true);
    try {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse e-mail invalide');
        $c = mail_cfg();
        if ($c['host'] !== '') {
            smtp_send($c, $to, $subject, $body);
        } else {
            $h = 'From: ' . mime_text($c['from_name']) . ' <' . $c['from'] . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
            if (!@mail($to, mime_text($subject), chunk_split(base64_encode($body)), $h)) {
                throw new RuntimeException('Aucun serveur de messagerie configuré');
            }
        }
    } catch (Throwable $e) {
        $err = substr($e->getMessage(), 0, 300);
        $h = mail_hint($err);
        if ($h !== '') $err .= ' — ' . $h;
    }
    try {
        db()->prepare('INSERT INTO emails(destinataire, sujet, statut, erreur, inscription_id) VALUES(?,?,?,?,?)')
            ->execute([$to, substr($subject, 0, 200), $err === null ? 'envoye' : 'echec', $err === null ? 'Remis au serveur en ' . round(microtime(true) - $t0, 1) . ' s' : substr($err, 0, 250), $inscId]);
    } catch (Throwable $e) { /* journal indisponible : on ignore */ }
    return [$err === null, $err];
}

// Contenu des e-mails. $type : recu, admis ou rejete. Retourne [sujet, corps]
function mail_inscription(array $i, string $type, string $matricule = '', string $motif = ''): array {
    $nom = trim(($i['prenom'] ?? '') . ' ' . ($i['nom'] ?? '') . ' ' . ($i['postnom'] ?? ''));
    $ecole = mail_cfg()['from_name'];
    $classe = (string)($i['classe'] ?? '');
    if ($type === 'admis') {
        $l = ['Bonjour ' . $nom . ',', '',
              'Nous avons le plaisir de vous informer que votre inscription a été ACCEPTÉE.',
              'Classe : ' . $classe,
              'Votre numéro matricule : ' . $matricule, '',
              'Conservez-le précieusement : il vous permettra de consulter vos résultats sur la page ' . base_url() . '/resultats.html'];
        if (paiement_actif()) {
            $p = paiement_info();
            $l[] = 'Une participation de ' . $p['montant'] . ' ' . $p['devise'] . ' est demandée pour consulter les résultats.';
        }
        $l = array_merge($l, ['', 'Cordialement,', 'La Direction – ' . $ecole]);
        return ['Inscription acceptée – ' . $ecole, implode("\n", $l)];
    }
    if ($type === 'rejete') {
        $l = ['Bonjour ' . $nom . ',', '',
              'Nous vous remercions de l’intérêt porté à notre établissement. Après examen de votre dossier, votre inscription n’a malheureusement pas été retenue.'];
        if ($motif !== '') $l[] = 'Motif : ' . $motif;
        $l = array_merge($l, ['', 'Cordialement,', 'La Direction – ' . $ecole]);
        return ['Inscription non retenue – ' . $ecole, implode("\n", $l)];
    }
    $l = ['Bonjour ' . $nom . ',', '',
          'Nous avons bien reçu votre demande d’inscription (dossier n° ' . ($i['id'] ?? '') . ') pour la classe : ' . $classe . '.',
          'Vous recevrez un nouvel e-mail dès que la Direction aura examiné votre dossier (admis ou rejeté).', '',
          'Cordialement,', 'La Direction – ' . $ecole];
    return ['Inscription reçue – ' . $ecole, implode("\n", $l)];
}
