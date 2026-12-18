<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;
use InvalidArgumentException;
require_once __DIR__ . '/email-template.php';

function initializeEmail(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_account_emails (user_id INTEGER PRIMARY KEY, email TEXT NOT NULL COLLATE NOCASE UNIQUE)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_password_links (
        token_hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL, email TEXT NOT NULL,
        credential TEXT NOT NULL, expires INTEGER NOT NULL, purpose TEXT NOT NULL
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_mail_settings (id INTEGER PRIMARY KEY CHECK(id=1), settings TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_mail_limits (bucket TEXT PRIMARY KEY, window INTEGER NOT NULL, attempts INTEGER NOT NULL)');
    $db->prepare('DELETE FROM portal_password_links WHERE expires <= ?')->execute([time()]);
    $db->prepare('DELETE FROM portal_mail_limits WHERE window < ?')->execute([intdiv(time(), 3600) - 1]);
}
function emailAddress(mixed $value, bool $optional = false): string
{
    if (!is_string($value)) throw new InvalidArgumentException('Bitte eine gültige E-Mail-Adresse eingeben.');
    $value = strtolower(trim($value));
    if ($optional && $value === '') return '';
    if (strlen($value) > 254 || !filter_var($value, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $value)) {
        throw new InvalidArgumentException('Bitte eine gültige E-Mail-Adresse eingeben.');
    }
    return $value;
}
function accountEmail(PDO $db, int $id): string
{
    $stmt = $db->prepare('SELECT email FROM portal_account_emails WHERE user_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetchColumn() ?: '';
}
function saveAccountEmail(PDO $db, int $id, string $email): void
{
    $email = emailAddress($email, true);
    if ($email === accountEmail($db, $id)) return;
    $stmt = $db->prepare('SELECT user_id FROM portal_account_emails WHERE email = ? AND user_id != ?');
    $stmt->execute([$email, $id]);
    $duplicate = $stmt->fetchColumn(); $stmt->closeCursor();
    if ($email !== '' && $duplicate) throw new InvalidArgumentException('Diese E-Mail-Adresse ist bereits einem anderen Konto zugeordnet.');
    $db->prepare('DELETE FROM portal_password_links WHERE user_id = ?')->execute([$id]);
    if ($email === '') $db->prepare('DELETE FROM portal_account_emails WHERE user_id = ?')->execute([$id]);
    else $db->prepare('INSERT INTO portal_account_emails VALUES (?, ?) ON CONFLICT(user_id) DO UPDATE SET email=excluded.email')->execute([$id, $email]);
}
function mailSettings(PDO $db): array
{
    $raw = $db->query('SELECT settings FROM portal_mail_settings WHERE id=1')->fetchColumn();
    return ($raw ? json_decode($raw, true, flags: JSON_THROW_ON_ERROR) : []) + [
        'host'=>'', 'port'=>587, 'security'=>'tls', 'username'=>'', 'password'=>'', 'from'=>'', 'name'=>'Produktionsportal',
    ];
}
function validatedMailSettings(PDO $db, array $input): array
{
    $settings = mailSettings($db);
    $settings['host'] = settingsText($input, 'mail_host', 253);
    if (!preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/i', $settings['host'])) throw new InvalidArgumentException('Bitte den SMTP-Server als Hostnamen eingeben.');
    $settings['port'] = filter_var($input['mail_port'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
    $settings['security'] = $input['mail_security'] ?? null;
    if (!$settings['port'] || !in_array($settings['security'], ['tls','ssl'], true)) throw new InvalidArgumentException('Bitte SMTP-Port und Verschlüsselung prüfen.');
    $settings['from'] = emailAddress($input['mail_from'] ?? null);
    $settings['name'] = settingsText($input, 'mail_name', 120);
    $settings['username'] = settingsText($input, 'mail_username', 254);
    $password = $input['mail_password'] ?? '';
    if (!is_string($password) || strlen($password) > 2048 || preg_match('/[\r\n\x00]/', $password)) throw new InvalidArgumentException('Bitte SMTP-Passwort prüfen.');
    if ($password !== '') $settings['password'] = $password;
    if ($settings['username'] === '' || $settings['password'] === '') throw new InvalidArgumentException('SMTP-Benutzername und Passwort sind erforderlich.');
    return $settings;
}
function saveMailSettings(PDO $db, array $input): void
{
    $settings = validatedMailSettings($db, $input);
    $db->prepare('INSERT INTO portal_mail_settings VALUES (1, ?) ON CONFLICT(id) DO UPDATE SET settings=excluded.settings')->execute([json_encode($settings, JSON_THROW_ON_ERROR)]);
}
function sendPortalEmail(PDO $db, string $to, string $subject, string $body, ?array $settings = null, ?array $content = null): void
{
    $settings ??= mailSettings($db);
    if ($settings['host'] === '') throw new \RuntimeException('SMTP ist nicht eingerichtet.');
    foreach (['Exception','SMTP','PHPMailer'] as $class) require_once __DIR__ . '/vendor/phpmailer/' . $class . '.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $settings['host'];
    $mail->Port = (int) $settings['port'];
    $mail->SMTPSecure = $settings['security'];
    $mail->SMTPAuth = true;
    $mail->Username = $settings['username'];
    $mail->Password = $settings['password'];
    $mail->Timeout = 10;
    $mail->Timelimit = 20;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($settings['from'], $settings['name']);
    $mail->addAddress(emailAddress($to));
    $mail->Subject = $subject;
    $content ??= portalEmail($db, $subject, 'Hallo,', [$body]);
    $mail->isHTML(true);
    $mail->Body = $content['html'];
    $mail->AltBody = $content['text'];
    if ($content['logo']) $mail->addStringEmbeddedImage($content['logo']['logo'], 'portal-logo', 'logo', 'base64', $content['logo']['logo_type']);
    // SMTP may be slow; other portal requests must not wait on this session lock.
    $resumeSession = session_status() === PHP_SESSION_ACTIVE;
    if ($resumeSession) session_write_close();
    try { $mail->send(); }
    finally { if ($resumeSession) session_start(); }
}
function allowEmailRequest(PDO $db, string $bucket, int $maximum): bool
{
    $stmt = $db->prepare('INSERT INTO portal_mail_limits VALUES (?, ?, 1) ON CONFLICT(bucket) DO UPDATE SET
        attempts=CASE WHEN window=excluded.window THEN attempts+1 ELSE 1 END, window=excluded.window RETURNING attempts');
    $stmt->execute([hash('sha256', $bucket), intdiv(time(),3600)]);
    $count = $stmt->fetchColumn(); $stmt->closeCursor();
    return $count <= $maximum;
}
function createPasswordLink(PDO $db, array $config, int $id, string $purpose): array
{
    if (!in_array($purpose, ['invite','reset'], true)) throw new InvalidArgumentException('Ungültiger Linktyp.');
    $account = portalUser($db, $id);
    $email = accountEmail($db, $id);
    if (!$account || $email === '') throw new InvalidArgumentException('Ein aktives Konto mit E-Mail-Adresse ist erforderlich.');
    $value = token();
    $expires = time() + ($purpose === 'invite' ? 86400 : 3600);
    $db->prepare('INSERT INTO portal_password_links VALUES (?, ?, ?, ?, ?, ?)')->execute([
        hash('sha256',$value),$id,$email,hash('sha256',$account['password']),$expires,$purpose,
    ]);
    $issuer = httpsUrl($config['portal_url']);
    $parts = parse_url($issuer);
    $base = $parts['path'] ?? '/';
    $path = rtrim(str_ends_with($base, '/') ? $base : dirname($base), '/') . '/password.php';
    $url = 'https://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
    return ['hash'=>hash('sha256',$value), 'email'=>$email, 'url'=>withQuery($url,['token'=>$value]), 'expires'=>$expires];
}
function passwordEmail(PDO $db, array $config, int $id, string $purpose, array $link): array
{
    $invite = $purpose === 'invite';
    $subject = $invite ? 'Willkommen in deinem Produktionsportal' : 'Dein Passwort zurücksetzen';
    $account = portalUser($db, $id);
    $username = $account['username'] ?? '';
    $name = $username;
    $exists = $db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='portal_profiles'")->fetchColumn();
    if ($exists) {
        $stmt = $db->prepare('SELECT first_name, last_name FROM portal_profiles WHERE user_id=?');
        $stmt->execute([$id]); $profile = $stmt->fetch(PDO::FETCH_ASSOC); $stmt->closeCursor();
        if ($profile) $name = trim($profile['first_name'].' '.$profile['last_name']) ?: $username;
    }
    $paragraphs = $invite ? [
        'für dich wurde ein Zugang zum Produktionsportal eingerichtet. Schön, dass du dabei bist!',
        'Das Produktionsportal ist dein zentraler Einstieg zu den Anwendungen deines Teams. Du meldest dich einmal an und öffnest anschließend die für dich freigegebenen Dienste über die Übersicht oder das Dienste-Menü.',
        'So startest du: Lege über den Button unten dein persönliches Passwort fest. Melde dich danach mit deinem Benutzernamen am Portal an und prüfe unter Profil deinen Namen und dein Profilbild.',
        'Falls dir noch eine Anwendung fehlt, wende dich an die Administration deines Teams. Die Freigaben werden dort verwaltet.',
    ] : [
        'für dein Konto wurde ein Link zum Zurücksetzen des Passworts angefordert.',
        'Über den Button unten kannst du ein neues persönliches Passwort festlegen. Danach meldest du dich mit deinem Benutzernamen und dem neuen Passwort wieder am Portal an.',
    ];
    $footer = $invite
        ? 'Dein persönlicher Link ist 24 Stunden gültig und kann nur einmal verwendet werden. Teile ihn nicht mit anderen. Ist er abgelaufen, kann die Administration dir eine neue Einladung senden. Falls du diese Einladung nicht erwartet hast, kontaktiere dein Team.'
        : 'Dieser Link ist eine Stunde gültig und kann nur einmal verwendet werden. Falls du kein neues Passwort angefordert hast, ignoriere diese Nachricht. Dein Passwort bleibt dann unverändert. Teile diesen Link nicht mit anderen.';
    $content = portalEmail($db, $subject, 'Hallo '.$name.',', $paragraphs,
        ['Benutzername'=>$username, 'E-Mail'=>$link['email'], 'Portal'=>httpsUrl($config['portal_url'])],
        $invite ? 'Mein Passwort festlegen' : 'Neues Passwort festlegen', $link['url'], $footer);
    return ['subject'=>$subject] + $content;
}
function deliverPasswordLink(PDO $db, array $config, int $id, string $purpose): void
{
    $link = createPasswordLink($db,$config,$id,$purpose);
    try {
        $content = passwordEmail($db, $config, $id, $purpose, $link);
        sendPortalEmail($db, $link['email'], $content['subject'], $content['text'], null, $content);
    } catch (\Throwable $error) {
        $db->prepare('DELETE FROM portal_password_links WHERE token_hash=?')->execute([$link['hash']]);
        throw new \RuntimeException('Die E-Mail konnte nicht versendet werden. Bitte SMTP-Einstellungen prüfen und erneut senden.');
    }
}
function passwordLinkAccount(PDO $db, mixed $value): ?array
{
    if (!validToken($value)) return null;
    $stmt=$db->prepare('SELECT l.*, u.password FROM portal_password_links l JOIN users u ON u.id=l.user_id
        JOIN portal_account_emails e ON e.user_id=u.id AND e.email=l.email
        WHERE token_hash=? AND expires>? AND u.active=1');
    $stmt->execute([hash('sha256',$value),time()]);
    $row=$stmt->fetch(PDO::FETCH_ASSOC); $stmt->closeCursor();
    return $row && hash_equals($row['credential'],hash('sha256',$row['password'])) ? $row : null;
}
function redeemPasswordLink(PDO $db, mixed $value, array $input): void
{
    if (!is_string($input['password'] ?? null) || $input['password'] !== ($input['password_repeat'] ?? null)) throw new InvalidArgumentException('Die Passwörter stimmen nicht überein.');
    $hash=passwordHash($input['password']);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $link=passwordLinkAccount($db,$value);
        if (!$link) throw new InvalidArgumentException('Der Link ist ungültig oder abgelaufen. Bitte einen neuen Link anfordern.');
        $db->prepare('UPDATE users SET password=? WHERE id=?')->execute([$hash,$link['user_id']]);
        $db->prepare('DELETE FROM portal_password_links WHERE user_id=?')->execute([$link['user_id']]);
        $db->prepare('DELETE FROM portal_remembered_logins WHERE user_id=?')->execute([$link['user_id']]);
        foreach (['grants','portal_client_grants'] as $table) {
            $exists=$db->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
            $exists->execute([$table]); $found=$exists->fetchColumn(); $exists->closeCursor();
            if ($found) $db->prepare("DELETE FROM $table WHERE user_id=?")->execute([$link['user_id']]);
        }
        $db->exec('COMMIT');
    } catch (\Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
}
