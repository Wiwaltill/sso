<?php
declare(strict_types=1);

namespace ProductionPortal;

use PDO;

function httpsUrl(string $url): string
{
    if (!filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, "\\")
        || preg_match('/[\x00-\x20\x7f]/', $url)) {
        throw new \RuntimeException('Ungültige HTTPS-Adresse.');
    }
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['fragment'])) {
        throw new \RuntimeException('Ungültige HTTPS-Adresse.');
    }
    return $url;
}

function portalDb(string $root): PDO
{
    $file = $root . '/portal.sqlite';
    $mask = umask(0077);
    try {
        $db = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_TIMEOUT => 5]);
    } finally {
        umask($mask);
    }
    return $db;
}

function initializePortal(string $root, string $username, string $hash): void
{
    $db = portalDb($root);
    $db->beginTransaction();
    $db->exec('CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY, username TEXT UNIQUE NOT NULL, password TEXT NOT NULL,
        admin INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1,
        stromplaner INTEGER NOT NULL DEFAULT 0, "production-cloud" INTEGER NOT NULL DEFAULT 0
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS grants (
        code TEXT PRIMARY KEY, app TEXT NOT NULL, challenge TEXT NOT NULL,
        user_id INTEGER NOT NULL, expires INTEGER NOT NULL
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS login_attempts (
        address TEXT NOT NULL, window INTEGER NOT NULL, attempts INTEGER NOT NULL,
        PRIMARY KEY (address, window)
    )');
    $stmt = $db->prepare('INSERT INTO users (id, username, password, admin, stromplaner, "production-cloud")
        VALUES (1, ?, ?, 1, 1, 1)
        ON CONFLICT(id) DO UPDATE SET username = excluded.username, password = excluded.password');
    $stmt->execute([$username, $hash]);
    $db->commit();
}

function username(string $value): string
{
    $value = strtolower(trim($value));
    if (!preg_match('/\A[a-z0-9][a-z0-9._-]{2,63}\z/', $value)) {
        throw new \InvalidArgumentException('Benutzername: 3 bis 64 Zeichen aus a–z, 0–9, Punkt, Unterstrich oder Bindestrich.');
    }
    return $value;
}

function passwordHash(string $value): string
{
    if (strlen($value) < 12 || strlen($value) > 72 || str_contains($value, "\0")) {
        throw new \InvalidArgumentException('Das Passwort muss zwischen 12 und 72 Bytes lang sein.');
    }
    return password_hash($value, PASSWORD_BCRYPT);
}

function token(): string
{
    return bin2hex(random_bytes(32));
}

function validToken(mixed $value): bool
{
    return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
}

function withQuery(string $url, array $params): string
{
    return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function linkedUserId(array $config): int
{
    $root = $config['portal_path'];
    $portal = require $root . '/config.local.php';
    $app = $config['app'];
    httpsUrl($portal['apps'][$app]['url']);
    if (!isset($_GET['code'], $_GET['state'])) {
        $verifier = token();
        $state = token();
        $_SESSION['portal_pending'][$app] = [$state, $verifier, time() + 600];
        header('Location: ' . withQuery(httpsUrl($portal['portal_url']), [
            'app' => $app, 'state' => $state, 'challenge' => hash('sha256', $verifier),
        ]), true, 303);
        exit;
    }

    $pending = $_SESSION['portal_pending'][$app] ?? null;
    if (!$pending || $pending[2] <= time() || !validToken($_GET['state'])
        || !hash_equals($pending[0], $_GET['state']) || !validToken($_GET['code'])) {
        throw new \DomainException('Die Anmeldung ist abgelaufen. Bitte starte sie erneut.', 403);
    }
    unset($_SESSION['portal_pending'][$app]);

    $db = portalDb($root);
    $db->beginTransaction();
    $stmt = $db->prepare('DELETE FROM grants WHERE code = ? AND app = ? AND challenge = ? AND expires > ?
        RETURNING user_id');
    $stmt->execute([hash('sha256', $_GET['code']), $app, hash('sha256', $pending[1]), time()]);
    $subject = $stmt->fetchColumn();
    $stmt->closeCursor();
    $db->commit();
    $user = $subject ? portalUser($db, (int) $subject) : null;
    if (empty($user[$app])) {
        throw new \DomainException('Die Anmeldung konnte nicht bestätigt werden.', 403);
    }
    $id = $config['accounts'][$subject] ?? null;
    if (!is_int($id) || $id < 1) {
        throw new \DomainException('Für dieses Konto ist kein lokaler Zugang verknüpft.', 403);
    }
    return $id;
}

function portalUser(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function takeReturnPath(array $config): ?string
{
    $target = $_SESSION['portal_sso_return'] ?? null;
    unset($_SESSION['portal_sso_return']);
    if (!is_string($target) || !str_starts_with($target, '/') || str_starts_with($target, '//')
        || str_contains($target, "\\") || preg_match('/[\x00-\x20\x7f]/', $target)) {
        return null;
    }
    $portal = require $config['portal_path'] . '/config.local.php';
    $base = dirname(parse_url($portal['apps'][$config['app']]['url'], PHP_URL_PATH));
    return str_starts_with($target, rtrim($base, '/') . '/') ? $target : null;
}
