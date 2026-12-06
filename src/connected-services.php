<?php
declare(strict_types=1);

namespace ProductionPortal;

use InvalidArgumentException;
use PDO;

function initializeConnectedServices(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_clients (
        id TEXT PRIMARY KEY NOT NULL, secret_hash TEXT NOT NULL, name TEXT NOT NULL,
        description TEXT NOT NULL, url TEXT NOT NULL, callback TEXT NOT NULL, icon TEXT NOT NULL
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_status (
        client_id TEXT PRIMARY KEY NOT NULL, callback TEXT NOT NULL, confirmed_at INTEGER NOT NULL
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_users (
        client_id TEXT NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY (client_id, user_id)
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_grants (
        code TEXT PRIMARY KEY NOT NULL, client_id TEXT NOT NULL, challenge TEXT NOT NULL,
        user_id INTEGER NOT NULL, expires INTEGER NOT NULL
    )');
}

function connectedServices(PDO $db, int $userId, bool $all = false): array
{
    $stmt = $db->prepare('SELECT c.id, c.name, c.description, c.url, c.callback, c.icon, s.confirmed_at
        FROM portal_clients c LEFT JOIN portal_client_status s ON s.client_id = c.id AND s.callback = c.callback
        WHERE ? OR EXISTS (
        SELECT 1 FROM portal_client_users a WHERE a.client_id = c.id AND a.user_id = ?)
        ORDER BY c.name COLLATE NOCASE, c.id');
    $stmt->execute([(int) $all, $userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function confirmConnectedService(PDO $db, string $id, string $hash, string $callback): void
{
    $stmt = $db->prepare('INSERT INTO portal_client_status (client_id, callback, confirmed_at)
        SELECT id, callback, ? FROM portal_clients WHERE id = ? AND secret_hash = ? AND callback = ?
        ON CONFLICT(client_id) DO UPDATE SET callback = excluded.callback, confirmed_at = excluded.confirmed_at');
    $stmt->execute([time(), $id, $hash, $callback]);
}

function saveConnectedService(PDO $db, array $input): ?array
{
    [$name, $description, $url] = serviceFields($input);
    $callback = httpsServiceCallback($input, $url);
    $icon = $input['icon'] ?? '';
    if (!is_string($icon) || ($icon !== '' && !isset(serviceIconOptions()[$icon]))) {
        throw new InvalidArgumentException('Bitte ein verfügbares Symbol auswählen.');
    }
    $id = $input['client_id'] ?? '';
    if ($id !== '' && !validToken($id)) {
        throw new InvalidArgumentException('Ungültige Dienst-ID.');
    }
    $db->beginTransaction();
    $credentials = null;
    if ($id === '') {
        $id = token();
        $secret = token();
        $db->prepare('INSERT INTO portal_clients VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, hash('sha256', $secret), $name, $description, $url, $callback, $icon]);
        $credentials = ['id' => $id, 'secret' => $secret];
    } else {
        $stmt = $db->prepare('UPDATE portal_clients SET name = ?, description = ?, url = ?, callback = ?, icon = ? WHERE id = ?');
        $stmt->execute([$name, $description, $url, $callback, $icon, $id]);
        if ($stmt->rowCount() !== 1) {
            throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
        }
        $db->prepare('DELETE FROM portal_client_status WHERE client_id = ? AND callback <> ?')->execute([$id, $callback]);
        $db->prepare('DELETE FROM portal_client_grants WHERE client_id = ?')->execute([$id]);
    }
    $db->commit();
    return $credentials;
}

function saveConnectedServiceAccess(PDO $db, array $input): void
{
    $id = $input['client_id'] ?? null;
    if (!validToken($id)) {
        throw new InvalidArgumentException('Ungültige Dienst-ID.');
    }
    $users = $input['users'] ?? [];
    if (!is_array($users)) {
        throw new InvalidArgumentException('Ungültige Kontofreigaben.');
    }
    foreach ($users as $user) {
        if (!is_string($user) || !ctype_digit($user) || (int) $user < 1) {
            throw new InvalidArgumentException('Ungültige Kontofreigaben.');
        }
    }

    $db->beginTransaction();
    if (connectedServiceCallback($db, $id) === null) {
        throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
    }
    $db->prepare('DELETE FROM portal_client_users WHERE client_id = ? AND user_id IN (SELECT id FROM users WHERE active = 1)')->execute([$id]);
    $grant = $db->prepare('INSERT INTO portal_client_users SELECT ?, id FROM users WHERE id = ? AND active = 1
        ON CONFLICT(client_id, user_id) DO NOTHING');
    foreach ($users as $user) {
        $grant->execute([$id, (int) $user]);
    }
    $db->commit();
}

function defaultServiceCallback(string $url): string
{
    return rtrim(explode('?', $url, 2)[0], '/') . '/portal-login';
}

function httpsServiceCallback(array $input, string $url): string
{
    $value = settingsText($input, 'callback', 2048);
    try {
        $callback = httpsUrl($value !== '' ? $value : defaultServiceCallback($url));
        if (parse_url($callback, PHP_URL_QUERY) === null) {
            return $callback;
        }
    } catch (\RuntimeException) {
        // Use the form's validation message.
    }
    throw new InvalidArgumentException('Bitte eine HTTPS-Rücksprungadresse ohne URL-Parameter eingeben.');
}

function changeConnectedServiceKey(PDO $db, mixed $id, bool $remove): ?array
{
    if (!validToken($id)) {
        throw new InvalidArgumentException('Ungültige Dienst-ID.');
    }
    $db->beginTransaction();
    $secret = token();
    $stmt = $remove
        ? $db->prepare('DELETE FROM portal_clients WHERE id = ?')
        : $db->prepare('UPDATE portal_clients SET secret_hash = ? WHERE id = ?');
    $stmt->execute($remove ? [$id] : [hash('sha256', $secret), $id]);
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
    }
    $db->prepare('DELETE FROM portal_client_grants WHERE client_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM portal_client_status WHERE client_id = ?')->execute([$id]);
    if ($remove) {
        $db->prepare('DELETE FROM portal_client_users WHERE client_id = ?')->execute([$id]);
    }
    $db->commit();
    return $remove ? null : ['id' => $id, 'secret' => $secret];
}

function connectedServiceCallback(PDO $db, string $id): ?string
{
    $stmt = $db->prepare('SELECT callback FROM portal_clients WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetchColumn() ?: null;
}

function issueConnectedGrant(PDO $db, array $request, int $userId): string
{
    [$id, , $challenge, , $callback] = $request;
    $code = token();
    $db->prepare('DELETE FROM portal_client_grants WHERE expires <= ?')->execute([time()]);
    $stmt = $db->prepare('INSERT INTO portal_client_grants
        SELECT ?, c.id, ?, u.id, ? FROM portal_clients c JOIN portal_client_users a ON a.client_id = c.id
        JOIN users u ON u.id = a.user_id WHERE c.id = ? AND c.callback = ? AND u.id = ? AND u.active = 1');
    $stmt->execute([hash('sha256', $code), $challenge, time() + 60, $id, $callback, $userId]);
    if ($stmt->rowCount() !== 1) {
        throw new \DomainException('Für dieses Konto ist der Dienst nicht freigeschaltet oder die Verbindung wurde geändert.', 403);
    }
    return $code;
}

function redeemConnectedGrant(PDO $db, string $id, string $hash, string $code, string $verifier): ?string
{
    $stmt = $db->prepare('DELETE FROM portal_client_grants
        WHERE code = ? AND client_id = ? AND challenge = ? AND expires > ?
        AND EXISTS (SELECT 1 FROM portal_clients c WHERE c.id = client_id AND c.secret_hash = ?)
        AND EXISTS (SELECT 1 FROM portal_client_users a JOIN users u ON u.id = a.user_id
            WHERE a.client_id = portal_client_grants.client_id AND u.id = portal_client_grants.user_id AND u.active = 1)
        RETURNING user_id');
    $stmt->execute([hash('sha256', $code), $id, hash('sha256', $verifier), time(), $hash]);
    $subject = $stmt->fetchColumn();
    $stmt->closeCursor();
    return $subject === false ? null : (string) $subject;
}
