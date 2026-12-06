<?php
declare(strict_types=1);

use function ProductionPortal\{httpsUrl, portalDb, portalUser, token, validToken, withQuery, username, passwordHash};

require dirname(__DIR__) . '/src/local.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

$file = dirname(__DIR__) . '/config.local.php';
if (!file_exists($file) && !is_link($file)) {
    header('Location: install.php', true, 303);
    exit;
}

session_name('production_portal');
session_start([
    'use_strict_mode' => 1,
    'cookie_httponly' => 1,
    'cookie_secure' => 1,
    'cookie_samesite' => 'Lax',
]);

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$apps = [
    'stromplaner' => ['Stromplaner', 'Stromverteilung und Lasten für Veranstaltungen planen.', '↯'],
    'production-cloud' => ['Production Cloud', 'Produktionen, Showfiles und Dokumente öffnen.', '☁'],
];
$error = null;
$links = [];
$user = null;
$accounts = [];
$_SESSION['csrf'] ??= token();

try {
    $config = require $file;
    if (!isset($config['portal_url'])) {
        throw new DomainException('Die Konfiguration stammt aus einer älteren Installation. Siehe README zur Umstellung.', 503);
    }
    $db = portalDb(dirname(__DIR__));
    if (($_SESSION['expires'] ?? 0) > time()) {
        $user = portalUser($db, $_SESSION['user_id']);
        if (!$user || !hash_equals($_SESSION['credential'] ?? '', hash('sha256', $user['password']))) {
            unset($_SESSION['user_id'], $_SESSION['expires'], $_SESSION['credential']);
            $user = null;
        }
    }
    if (isset($_GET['app'], $_GET['state'], $_GET['challenge'])) {
        $app = $_GET['app'];
        if (!is_string($app) || !isset($apps[$app], $config['apps'][$app])
            || !validToken($_GET['state']) || !validToken($_GET['challenge'])) {
            throw new DomainException('Ungültige SSO-Anfrage.', 400);
        }
        $_SESSION['request'] = [$app, $_GET['state'], $_GET['challenge'], time() + 600];
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $csrf = $_POST['csrf'] ?? null;
        if (!validToken($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            throw new DomainException('Bitte lade das Portal neu und versuche es erneut.', 403);
        }
        $action = $_POST['action'] ?? '';
        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
        } elseif ($action === 'login') {
            $window = intdiv(time(), 900);
            $db->prepare('DELETE FROM login_attempts WHERE window < ?')->execute([$window - 1]);
            $stmt = $db->prepare('INSERT INTO login_attempts VALUES (?, ?, 1)
                ON CONFLICT(address, window) DO UPDATE SET attempts = attempts + 1 RETURNING attempts');
            $stmt->execute([$_SERVER['REMOTE_ADDR'] ?? '', $window]);
            $attempts = $stmt->fetchColumn();
            $stmt->closeCursor();
            if ($attempts > 20) {
                throw new DomainException('Zu viele Anmeldeversuche. Bitte warte bis zum nächsten Viertelstundenwechsel.', 429);
            }
            $name = $_POST['username'] ?? null;
            $password = $_POST['password'] ?? null;
            $stmt = $db->prepare('SELECT * FROM users WHERE username = ? AND active = 1');
            $stmt->execute([is_string($name) ? strtolower(trim($name)) : '']);
            $account = $stmt->fetch(PDO::FETCH_ASSOC);
            $hash = $account['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
            if (!is_string($password) || strlen($password) > 72 || str_contains($password, chr(0))
                || !password_verify($password, $hash) || !$account) {
                throw new DomainException('Benutzername oder Passwort ist ungültig.', 401);
            }
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['id'];
            $_SESSION['expires'] = time() + 1800;
            $_SESSION['credential'] = hash('sha256', $account['password']);
            $_SESSION['csrf'] = token();
        } elseif ($action === 'account' && !empty($user['admin'])) {
            $name = username(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $hash = $password === '' ? null : passwordHash($password);
            $active = isset($_POST['active']) ? 1 : 0;
            $stromplaner = isset($_POST['stromplaner']) ? 1 : 0;
            $cloud = isset($_POST['production-cloud']) ? 1 : 0;
            if (isset($_POST['id'])) {
                $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new DomainException('Ungültiges Konto.', 400);
                }
                $stmt = $db->prepare('UPDATE users SET password = COALESCE(?, password), active = ?,
                    stromplaner = ?, "production-cloud" = ? WHERE id = ? AND username = ? AND admin = 0');
                $stmt->execute([$hash, $active, $stromplaner, $cloud, $id, $name]);
            } else {
                if ($hash === null) {
                    throw new InvalidArgumentException('Für ein neues Konto ist ein Passwort erforderlich.');
                }
                $stmt = $db->prepare('INSERT INTO users (username, password, active, stromplaner, "production-cloud")
                    VALUES (?, ?, ?, ?, ?) ON CONFLICT(username) DO NOTHING');
                $stmt->execute([$name, $hash, $active, $stromplaner, $cloud]);
                if ($stmt->rowCount() === 0) {
                    throw new InvalidArgumentException('Der Benutzername ist bereits vergeben.');
                }
            }
        } else {
            throw new DomainException('Für diese Aktion fehlt die Freigabe.', 403);
        }
        header('Location: index.php', true, 303);
        exit;
    }

    $request = $_SESSION['request'] ?? null;
    if ($request && $request[3] <= time()) {
        unset($_SESSION['request']);
        $request = null;
    }
    if ($user && $request) {
        unset($_SESSION['request']);
        [$app, $state, $challenge] = $request;
        if (empty($user[$app])) {
            throw new DomainException('Für dieses Konto ist die Anwendung nicht freigeschaltet.', 403);
        }
        $code = token();
        $db->prepare('DELETE FROM grants WHERE expires <= ?')->execute([time()]);
        $db->prepare('INSERT INTO grants VALUES (?, ?, ?, ?, ?)')->execute([
            hash('sha256', $code), $app, $challenge, $user['id'], time() + 60,
        ]);
        header('Location: ' . withQuery(httpsUrl($config['apps'][$app]['url']), ['code' => $code, 'state' => $state]), true, 303);
        exit;
    }

    foreach ($apps as $key => $app) {
        if (!empty($user[$key])) {
            $links[$key] = httpsUrl($config['apps'][$key]['url']);
        }
    }
    if (!empty($user['admin'])) {
        $accounts = $db->query('SELECT id, username, admin, active, stromplaner, "production-cloud"
            FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    $error = $exception->getMessage();
} catch (DomainException $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(500);
    $error = 'Das Portal ist derzeit nicht verfügbar.';
    error_log('Production Portal: ' . get_class($exception));
}
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Produktionsportal</title>
<link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="shell">
    <a class="brand" href="index.php"><span aria-hidden="true">▦</span> Produktionsportal</a>
    <?php if ($user): ?>
        <form method="post" action="index.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <button name="action" value="logout" type="submit">Vom Portal abmelden</button>
        </form>
    <?php endif ?>
</header>
<main class="shell">
    <h1><?= $user ? 'Deine Anwendungen' : 'Anmelden' ?></h1>
    <?php if ($error): ?><p role="alert" class="notice"><?= e($error) ?></p><?php endif ?>
    <?php if (!$user): ?>
        <p>Öffne Stromplaner und Production Cloud mit deinem zentralen Konto.</p>
        <form method="post" action="index.php" class="setup-form">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <label>Benutzername<input name="username" autocomplete="username" maxlength="64" required></label>
            <label>Passwort<input type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
            <button class="primary" type="submit" name="action" value="login">Anmelden</button>
        </form>
    <?php else: ?>
        <p>Angemeldet als <?= e($user['username']) ?></p>
        <?php if (!$links): ?><p class="notice">Für dein Konto ist noch keine Anwendung freigeschaltet.</p><?php endif ?>
        <div class="apps">
            <?php foreach ($links as $key => $link): ?>
                <?php [$name, $description, $symbol] = $apps[$key]; ?>
                <a class="app <?= e($key) ?>" href="<?= e($link) ?>">
                    <span class="icon" aria-hidden="true"><?= e($symbol) ?></span>
                    <h2><?= e($name) ?></h2>
                    <p><?= e($description) ?></p>
                    <span class="open">Öffnen <span aria-hidden="true">→</span></span>
                </a>
            <?php endforeach ?>
        </div>
    <?php endif ?>
<?php if ($accounts): ?>
    <section class="setup-panel">
        <h2>Portalkonten</h2>
        <?php foreach (array_merge($accounts, [null]) as $account): ?>
            <?php if (!empty($account['admin'])): ?>
                <p><?= e($account['username']) ?> · ID <?= (int) $account['id'] ?> · Administrator</p>
                <?php continue ?>
            <?php endif ?>
            <details>
                <summary><?= $account ? e($account['username']) . ' · ID ' . (int) $account['id'] : 'Konto anlegen' ?></summary>
                <form method="post" action="index.php" class="setup-form">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <?php if ($account): ?><input type="hidden" name="id" value="<?= (int) $account['id'] ?>"><?php endif ?>
                    <label>Benutzername<input name="username" value="<?= e($account['username'] ?? '') ?>" maxlength="64" required <?= $account ? 'readonly' : '' ?>></label>
                    <label><?= $account ? 'Neues Passwort (optional)' : 'Passwort' ?><input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" <?= $account ? '' : 'required' ?>></label>
                    <label><input type="checkbox" name="active" <?= ($account['active'] ?? !$account) ? 'checked' : '' ?>> Aktiv</label>
                    <?php foreach ($apps as $key => [$name]): ?>
                        <label><input type="checkbox" name="<?= e($key) ?>" <?= !empty($account[$key]) ? 'checked' : '' ?>> <?= e($name) ?></label>
                    <?php endforeach ?>
                    <button class="primary" type="submit" name="action" value="account">Konto speichern</button>
                </form>
            </details>
        <?php endforeach ?>
    </section>
<?php endif ?>
</main>
</body>
</html>
