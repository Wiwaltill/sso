<?php
declare(strict_types=1);

use function ProductionPortal\{httpsUrl, portalDb, portalUser, token, validToken, withQuery, username, passwordHash, defaultDesign, portalSettings, saveDesign, saveService, brandInk};

require dirname(__DIR__) . '/src/local.php';
require dirname(__DIR__) . '/src/settings.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$styleNonce = base64_encode(random_bytes(18));
header("Content-Security-Policy: style-src 'self' 'nonce-$styleNonce'; img-src 'self' blob: data:; default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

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

function serviceIcon(string $icon): void
{
    ?>
    <svg class="service-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <?php if ($icon === 'stromplaner'): ?>
            <path d="m13 2-9 12h7l-1 8 10-12h-7z"/>
        <?php elseif ($icon === 'production-cloud'): ?>
            <path d="M7 18a5 5 0 1 1 1.6-9.7 6 6 0 0 1 11.6 2 4 4 0 0 1-1.2 7.7Z"/>
        <?php else: ?>
            <circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>
        <?php endif ?>
    </svg>
    <?php
}

$apps = [
    'stromplaner' => ['Stromplaner', 'Stromverteilung und Lasten für Veranstaltungen planen.'],
    'production-cloud' => ['Production Cloud', 'Produktionen, Showfiles und Dokumente öffnen.'],
];
$error = null;
$links = [];
$user = null;
$accounts = [];
$design = defaultDesign();
$services = [];
$hasLogo = false;
$page = ($_GET['page'] ?? '') === 'system' ? 'system' : 'home';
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
    $settings = portalSettings($db);
    $design = $settings['design'];
    $hasLogo = $settings['has_logo'];
    $services = $settings['services'];
    if (isset($_GET['app'], $_GET['state'], $_GET['challenge'])) {
        $app = $_GET['app'];
        if (!is_string($app) || !isset($apps[$app], $config['apps'][$app])
            || !validToken($_GET['state']) || !validToken($_GET['challenge'])) {
            throw new DomainException('Ungültige SSO-Anfrage.', 400);
        }
        $_SESSION['request'] = [$app, $_GET['state'], $_GET['challenge'], time() + 600];
    }
    if ($page === 'system' && empty($user['admin'])) {
        throw new DomainException('Die Systemeinstellungen sind Administratoren vorbehalten.', 403);
    }
    if ($page === 'system') {
        $accounts = $db->query('SELECT id, username, admin, active, stromplaner, "production-cloud"
            FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $csrf = $_POST['csrf'] ?? null;
        if (!validToken($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            throw new DomainException('Bitte lade das Portal neu und versuche es erneut.', 403);
        }
        $action = $_POST['action'] ?? '';
        $destination = 'index.php';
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
        } elseif ($action === 'design' && !empty($user['admin'])) {
            saveDesign($db, $_POST, $_FILES['logo'] ?? []);
            $_SESSION['notice'] = 'Design gespeichert.';
            $destination .= '?page=system#design';
        } elseif (in_array($action, ['service', 'service_delete'], true) && !empty($user['admin'])) {
            saveService($db, $_POST, $action === 'service_delete');
            $_SESSION['notice'] = $action === 'service_delete' ? 'Dienst entfernt.' : 'Dienst gespeichert.';
            $destination .= '?page=system#services';
        } elseif ($action === 'account' && !empty($user['admin'])) {
            $destination .= '?page=system#accounts';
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
            $_SESSION['notice'] = 'Konto gespeichert.';
        } else {
            throw new DomainException('Für diese Aktion fehlt die Freigabe.', 403);
        }
        header('Location: ' . $destination, true, 303);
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
$showSystem = $page === 'system' && !empty($user['admin']);
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
$cards = [];
if ($user) {
    foreach ($links as $key => $link) {
        [$name, $description] = $apps[$key];
        $cards[] = ['name' => $name, 'description' => $description, 'url' => $link, 'icon' => $key];
    }
    foreach ($services as $service) {
        $cards[] = $service + ['icon' => 'website'];
    }
}
$title = ($design['company_name'] !== '' ? $design['company_name'] . ' · ' : '') . 'Produktionsportal';
?>
<!doctype html>
<html lang="de" data-default-theme="<?= e($design['theme']) ?>" data-bs-theme="<?= $design['theme'] === 'dark' ? 'dark' : 'light' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($showSystem ? 'System · ' . $title : $title) ?></title>
<script src="theme.js"></script>
<?php if ($cards): ?><script src="services-menu.js" defer></script><?php endif ?>
<link rel="stylesheet" href="assets/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="portal.css?v=<?= (int) filemtime(__DIR__ . '/portal.css') ?>">
<style nonce="<?= e($styleNonce) ?>">
:root {
    --portal-primary: <?= e($design['primary_color']) ?>;
    --portal-primary-rgb: <?= implode(', ', array_map('hexdec', str_split(substr($design['primary_color'], 1), 2))) ?>;
    --portal-primary-ink: <?= brandInk($design['primary_color']) ?>;
    --portal-header: <?= e($design['header_color']) ?>;
    --portal-header-ink: <?= brandInk($design['header_color']) ?>;
    <?php if ($design['background_color'] !== ''): ?>
    --portal-background: <?= e($design['background_color']) ?>;
    --portal-background-ink: <?= brandInk($design['background_color']) ?>;
    <?php endif ?>
}
</style>
</head>
<body>
<nav class="navbar navbar-expand navbar-dark sticky-top shadow-sm portal-navbar" aria-label="Hauptnavigation">
    <div class="container portal-header-container flex-wrap column-gap-3">
        <a class="navbar-brand d-flex align-items-center gap-2 me-0" href="index.php">
            <?php if ($hasLogo): ?><img class="portal-logo" src="brand-logo.php" alt=""><?php endif ?>
            <span class="text-truncate"><?= e($title) ?></span>
        </a>
        <?php if ($user): ?>
            <div class="navbar-nav me-auto">
                <a class="nav-link <?= $page === 'home' ? 'active' : '' ?>" href="index.php" <?= $page === 'home' ? 'aria-current="page"' : '' ?>>
                    <svg class="service-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7M5 9v12h5v-6h4v6h5V9"/></svg>
                    <span>Übersicht</span>
                </a>
                <?php if (!empty($user['admin'])): ?>
                    <a class="nav-link <?= $showSystem ? 'active' : '' ?>" href="?page=system" <?= $showSystem ? 'aria-current="page"' : '' ?>>
                        <svg class="service-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10 3-.8 2.4-2 .9-2.3-.9-1.6 2.8 1.7 1.8v2.3L3.3 14l1.6 2.8 2.3-.8 2 .9.8 2.4h3.2l.8-2.4 2-.9 2.3.8 1.6-2.8-1.7-1.7V10l1.7-1.8-1.6-2.8-2.3.9-2-.9-.8-2.4z"/><circle cx="11.6" cy="11.2" r="2.7"/></svg>
                        <span>System</span>
                    </a>
                <?php endif ?>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2 portal-nav-tools">
                <?php if ($cards): ?>
                    <details class="nav-item dropdown services-menu" id="services-menu">
                        <summary class="nav-link dropdown-toggle px-2">
                            <svg class="service-icon me-1" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                <path d="M1 1h3v3H1zm5.5 0h3v3h-3zM12 1h3v3h-3zM1 6.5h3v3H1zm5.5 0h3v3h-3zm5.5 0h3v3h-3zM1 12h3v3H1zm5.5 0h3v3h-3zm5.5 0h3v3h-3z"/>
                            </svg>
                            Dienste
                        </summary>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm mt-1" aria-label="Dienste">
                            <?php foreach ($cards as $card): ?>
                                <li>
                                    <a class="dropdown-item d-flex align-items-start gap-2" href="<?= e($card['url']) ?>" target="_blank" rel="noopener noreferrer">
                                        <?php serviceIcon($card['icon']); ?>
                                        <span dir="auto"><?= e($card['name']) ?><span class="visually-hidden"> (öffnet in einem neuen Tab)</span></span>
                                    </a>
                                </li>
                            <?php endforeach ?>
                        </ul>
                    </details>
                <?php endif ?>
                <div class="portal-theme-control nav-link px-2" title="Darstellung wählen">
                    <svg class="service-icon" viewBox="0 0 16 16" aria-hidden="true"><circle cx="8" cy="8" r="6.5" fill="none" stroke="currentColor"/><path d="M8 1.5a6.5 6.5 0 0 0 0 13z" fill="currentColor"/></svg>
                    <svg class="portal-theme-caret" viewBox="0 0 16 16" aria-hidden="true"><path d="m3 6 5 5 5-5z" fill="currentColor"/></svg>
                    <select id="personal-theme" aria-label="Darstellung wählen">
                    <option value="">Portalstandard</option>
                    <option value="system">System</option>
                    <option value="light">Hell</option>
                    <option value="dark">Dunkel</option>
                    </select>
                </div>
                <form method="post" action="index.php">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <button class="nav-link px-2" name="action" value="logout" type="submit" aria-label="Abmelden" title="Abmelden">
                        <svg class="service-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17v3H4V4h6v3m4 1 4 4-4 4m4-4H8"/></svg>
                    </button>
                </form>
            </div>
        <?php endif ?>
    </div>
</nav>
<main class="container <?= $user && !$showSystem ? 'portal-overview' : 'portal-container' ?> py-4">
    <?php if ($error): ?><div role="alert" class="alert alert-danger"><?= e($error) ?></div><?php endif ?>
    <?php if ($notice): ?><div role="status" class="alert alert-success"><?= e($notice) ?></div><?php endif ?>
    <?php if (!$user): ?>
        <section class="card shadow-sm mx-auto portal-login">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Anmelden</h1>
                <form method="post" action="index.php" class="vstack gap-3">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <label class="form-label mb-0">Benutzername<input class="form-control" name="username" autocomplete="username" maxlength="64" required></label>
                    <label class="form-label mb-0">Passwort<input class="form-control" type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
                    <button class="btn btn-primary align-self-start" type="submit" name="action" value="login">Anmelden</button>
                </form>
            </div>
        </section>
    <?php elseif ($showSystem): ?>
        <?php require dirname(__DIR__) . '/src/system-view.php'; ?>
    <?php else: ?>
        <h1 class="h3">Deine Anwendungen</h1>
        <p class="portal-account mb-4">Angemeldet als <?= e($user['username']) ?></p>
        <?php if (!$cards && !$error): ?><div class="alert alert-info">Für dein Konto sind noch keine Anwendungen verfügbar.</div><?php endif ?>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 row-cols-xl-6 mb-3 g-4">
            <?php foreach ($cards as $card): ?>
                <div class="col">
                    <a class="card portal-service h-100" href="<?= e($card['url']) ?>" target="_blank" rel="noopener noreferrer">
                        <div class="card-body">
                            <h2 class="card-title h5 text-break" dir="auto">
                                <?php serviceIcon($card['icon']); ?>
                                <?= e($card['name']) ?>
                                <svg class="service-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M14 4h6v6m0-6-9 9m7-1v7a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h7"/>
                                </svg>
                                <span class="visually-hidden">(öffnet in einem neuen Tab)</span>
                            </h2>
                            <?php if ($card['description'] !== ''): ?>
                                <p class="card-subtitle text-body-secondary text-break mb-0" dir="auto"><?= e($card['description']) ?></p>
                            <?php endif ?>
                        </div>
                    </a>
                </div>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</main>
</body>
</html>
