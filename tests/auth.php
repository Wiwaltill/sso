<?php
declare(strict_types=1);
require __DIR__ . '/../src/local.php';
require __DIR__ . '/../src/auth.php';
use function ProductionPortal\{initializeRememberedLogins, rememberedAccount, rememberLogin, forgetRememberedLogin, loginReturnTarget};

ob_start();
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, active INTEGER, password TEXT)');
$db->exec("INSERT INTO users VALUES (1, 1, 'password-hash')");
initializeRememberedLogins($db);
initializeRememberedLogins($db); // Existing installations can initialize repeatedly.
$key = str_repeat('a', 64);
$add = static function (int $expires, string $credential = 'password-hash') use ($db, $key): void {
    $db->prepare('INSERT OR REPLACE INTO portal_remembered_logins VALUES (?, 1, ?, ?)')
        ->execute([hash('sha256', $key), hash('sha256', $credential), $expires]);
    $_COOKIE['production_portal_remember'] = $key;
};
check(rememberedAccount($db) === null, 'No cookie must not authenticate');
$add(time() + 60);
check(rememberedAccount($db)['id'] === 1, 'Valid token must authenticate');
$add(time() - 1);
check(rememberedAccount($db) === null, 'Expired token must fail');
$add(time() + 60, 'old-password');
check(rememberedAccount($db) === null, 'Password change must invalidate token');
$add(time() + 60);
$db->exec('UPDATE users SET active = 0');
check(rememberedAccount($db) === null, 'Inactive account must fail');
$db->exec('UPDATE users SET active = 1');
$add(time() + 60);
forgetRememberedLogin($db);
$_COOKIE['production_portal_remember'] = $key;
check(rememberedAccount($db) === null, 'Logout must revoke token in database');
rememberLogin($db, ['id' => 1, 'password' => 'password-hash']);
$row = $db->query('SELECT * FROM portal_remembered_logins')->fetch(PDO::FETCH_ASSOC);
check(strlen($row['token_hash']) === 64 && $row['expires'] >= time() + 29 * 86400, 'Remember login must store a bounded 30-day token hash');
check(loginReturnTarget('index.php?page=system#design') === 'index.php?page=system#design', 'Preserve page and section');
check(loginReturnTarget('index.php?page=team&access=abc#service-access') === 'index.php?page=team&access=abc#service-access', 'Preserve account access view');
foreach (['https://evil.example/index.php?page=team', '//evil.example/index.php?page=team', "index.php?page=team#x\r\nX-Test:yes", 'index.php?page=unknown', ['page' => 'team']] as $bad) {
    $target = loginReturnTarget($bad);
    check(!str_contains($target, 'evil.example') && !str_contains($target, "\r") && !str_contains($target, "\n"), 'Reject unsafe return targets');
}
check(loginReturnTarget('index.php?page=system&client_id=secret') === 'index.php?page=system', 'Do not replay SSO parameters');
echo "Authentication regression checks passed.\n";
ob_end_flush();
