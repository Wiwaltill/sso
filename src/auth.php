<?php
declare(strict_types=1);

namespace ProductionPortal;

use PDO;

const REMEMBER_COOKIE = 'production_portal_remember';
const REMEMBER_SECONDS = 30 * 86400;

function initializeRememberedLogins(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_remembered_logins (
        token_hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL,
        credential TEXT NOT NULL, expires INTEGER NOT NULL
    )');
    $db->prepare('DELETE FROM portal_remembered_logins WHERE expires <= ?')->execute([time()]);
}

function rememberCookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires' => $expires,
        'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/') . '/',
        'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function forgetRememberedLogin(PDO $db): void
{
    $value = $_COOKIE[REMEMBER_COOKIE] ?? null;
    if (validToken($value)) {
        $db->prepare('DELETE FROM portal_remembered_logins WHERE token_hash = ?')
            ->execute([hash('sha256', $value)]);
    }
    rememberCookie('', time() - 3600);
    unset($_COOKIE[REMEMBER_COOKIE]);
}

function rememberLogin(PDO $db, array $account): void
{
    forgetRememberedLogin($db);
    $value = token();
    $expires = time() + REMEMBER_SECONDS;
    $db->prepare('INSERT INTO portal_remembered_logins VALUES (?, ?, ?, ?)')
        ->execute([hash('sha256', $value), $account['id'], hash('sha256', $account['password']), $expires]);
    rememberCookie($value, $expires);
}

function rememberedAccount(PDO $db): ?array
{
    $value = $_COOKIE[REMEMBER_COOKIE] ?? null;
    if (!validToken($value)) return null;
    $stmt = $db->prepare('SELECT * FROM portal_remembered_logins WHERE token_hash = ? AND expires > ?');
    $stmt->execute([hash('sha256', $value), time()]);
    $login = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    $account = $login ? portalUser($db, (int) $login['user_id']) : null;
    if (!$account || !hash_equals($login['credential'], hash('sha256', $account['password']))) {
        forgetRememberedLogin($db);
        return null;
    }
    return $account;
}

// Only portal routes are accepted, never an arbitrary redirect URL.
function loginReturnTarget(mixed $value): string
{
    if (!is_string($value) || strlen($value) > 2048) return 'index.php';
    $parts = parse_url($value);
    if (!$parts || ($parts['path'] ?? '') !== 'index.php'
        || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) return 'index.php';
    parse_str($parts['query'] ?? '', $query);
    $page = $query['page'] ?? '';
    if (!in_array($page, ['profile', 'team', 'system', 'updates'], true)) return 'index.php';
    $params = ['page' => $page];
    foreach (['edit', 'access'] as $key) {
        if (isset($query[$key]) && is_string($query[$key]) && preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/', $query[$key])) {
            $params[$key] = $query[$key];
        }
    }
    $fragment = $parts['fragment'] ?? '';
    return withQuery('index.php', $params)
        . (preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/', $fragment) ? '#' . $fragment : '');
}
