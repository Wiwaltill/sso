<?php
declare(strict_types=1);

use function ProductionPortal\{httpsUrl, portalDb, portalUser, token, validToken, withQuery, username, passwordHash, defaultDesign, portalSettings, saveDesign, saveService, saveSsoService, removeSsoService, serviceIconOptions, brandInk, initializeProfiles, profileFields, saveProfile, changeProfilePassword};
use function ProductionPortal\{initializeConnectedServices, connectedServices, saveConnectedService, saveConnectedServiceAccess, changeConnectedServiceKey, connectedServiceCallback, issueConnectedGrant, connectedApi};

use function ProductionPortal\{initializeRememberedLogins, rememberedAccount, rememberLogin, forgetRememberedLogin, loginReturnTarget};

require dirname(__DIR__) . '/src/local.php';
require dirname(__DIR__) . '/src/auth.php';
require dirname(__DIR__) . '/src/settings.php';
require dirname(__DIR__) . '/src/profile.php';
require dirname(__DIR__) . '/src/connected-services.php';
require dirname(__DIR__) . '/src/connected-api.php';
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

if (isset($_GET['api'])) {
    connectedApi(dirname(__DIR__), $file, $_GET['api']);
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
    $icon = match ($icon) {
        'production-cloud' => 'cloud',
        'website' => 'globe',
        default => $icon,
    };
    $glyph = serviceIconOptions()[$icon][1] ?? serviceIconOptions()['globe'][1];
    echo '<span class="service-icon service-font-icon" aria-hidden="true">&#' . $glyph . ';</span>';
}

function profileName(array $account): string
{
    return trim(($account['first_name'] ?? '') . ' ' . ($account['last_name'] ?? '')) ?: $account['username'];
}

function profileAvatar(array $account, bool $large = false): void
{
    $class = 'profile-avatar' . ($large ? ' profile-avatar-lg' : '');
    $name = profileName($account);
    ?>
    <?php if (!empty($account['avatar_type'])): ?>
        <img class="<?= $class ?>" src="avatar.php?id=<?= (int) $account['id'] ?>" alt="" decoding="async">
    <?php else: ?>
        <span class="<?= $class ?> profile-avatar-placeholder" aria-hidden="true"><?= e(preg_match('/\A\X/u', $name, $match) ? strtoupper($match[0]) : '?') ?></span>
    <?php endif ?>
    <?php
}

$apps = [
    'production-cloud' => ['Production Cloud', 'Produktionen, Showfiles und Dokumente öffnen.'],
];
$error = null;
$links = [];
$user = null;
$accounts = [];
$design = defaultDesign();
$services = [];
$connectedCards = [];
$unassignedClients = [];
$managedClients = [];
$pairingUsers = [];
$clientAccess = [];
$ssoServices = [];
$disabledSso = [];
$serviceIcons = [];
$hasLogo = false;
$requestedPage = $_GET['page'] ?? '';
$page = in_array($requestedPage, ['system', 'team', 'profile'], true) ? $requestedPage : 'home';
$_SESSION['csrf'] ??= token();

try {
    $config = require $file;
    if (!isset($config['portal_url'])) {
        throw new DomainException('Die Konfiguration stammt aus einer älteren Installation. Siehe README zur Umstellung.', 503);
    }
    $db = portalDb(dirname(__DIR__));
    initializeRememberedLogins($db);
    if (($_SESSION['expires'] ?? 0) > time()) {
        $user = portalUser($db, $_SESSION['user_id']);
        if (!$user || !hash_equals($_SESSION['credential'] ?? '', hash('sha256', $user['password']))) {
            unset($_SESSION['user_id'], $_SESSION['expires'], $_SESSION['credential']);
            $user = null;
        }
    }
    if (!$user && ($user = rememberedAccount($db))) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['expires'] = time() + 1800;
        $_SESSION['credential'] = hash('sha256', $user['password']);
    }
    if ($user) {
        initializeProfiles($db);
        $user += profileFields($db, (int) $user['id']);
    }
    initializeConnectedServices($db);
    $settings = portalSettings($db);
    $design = $settings['design'];
    $hasLogo = $settings['has_logo'];
    $services = $settings['services'];
    $ssoServices = $settings['sso_services'];
    $disabledSso = $settings['disabled_sso'];
    $serviceIcons = $settings['service_icons'];
    if (isset($_GET['client_id'])) {
        $id = $_GET['client_id'];
        $state = $_GET['state'] ?? null;
        $challenge = $_GET['challenge'] ?? null;
        $callback = validToken($id) ? connectedServiceCallback($db, $id) : null;
        if ($callback === null || !validToken($state) || !validToken($challenge)) {
            throw new DomainException('Ungültige SSO-Anfrage.', 400);
        }
        $_SESSION['request'] = [$id, $state, $challenge, time() + 600, $callback];
    } elseif (isset($_GET['app'], $_GET['state'], $_GET['challenge'])) {
        $app = $_GET['app'];
        if (!is_string($app) || !isset($apps[$app], $config['apps'][$app])
            || !validToken($_GET['state']) || !validToken($_GET['challenge'])) {
            throw new DomainException('Ungültige SSO-Anfrage.', 400);
        }
        if (in_array($app, $disabledSso, true)) {
            throw new DomainException('Dieser SSO-Dienst ist derzeit deaktiviert.', 403);
        }
        $_SESSION['request'] = [$app, $_GET['state'], $_GET['challenge'], time() + 600];
    }
    if (in_array($page, ['system', 'team'], true) && $user && empty($user['admin'])) {
        throw new DomainException('Dieser Bereich ist Administratoren vorbehalten.', 403);
    }
    if ($user && in_array($page, ['system', 'team'], true)) {
        $managedClients = connectedServices($db, (int) $user['id'], true);
    }
    if ($user && $page === 'team') {
        $clientAccess = $db->query('SELECT client_id, user_id FROM portal_client_users')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
        $accounts = $db->query("SELECT users.id, username, admin, active, \"production-cloud\",
            first_name, last_name, avatar_type FROM users LEFT JOIN portal_profiles ON user_id = users.id
            ORDER BY active DESC, COALESCE(NULLIF(TRIM(first_name || ' ' || last_name), ''), username) COLLATE NOCASE")
            ->fetchAll(PDO::FETCH_ASSOC);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && ($user || in_array($_POST['action'] ?? '', ['login', 'logout'], true))) {
        $csrf = $_POST['csrf'] ?? null;
        if (!validToken($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            throw new DomainException('Bitte lade das Portal neu und versuche es erneut.', 403);
        }
        $action = $_POST['action'] ?? '';
        $destination = 'index.php';
        if ($action === 'logout') {
            forgetRememberedLogin($db);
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
            if (($_POST['remember'] ?? '') === '1') {
                rememberLogin($db, $account);
            } else {
                forgetRememberedLogin($db);
            }
            $destination = loginReturnTarget($_POST['return_to'] ?? null);
        } elseif ($action === 'profile' && $user) {
            saveProfile($db, (int) $user['id'], $_POST, $_FILES['avatar'] ?? []);
            $_SESSION['notice'] = 'Profil gespeichert.';
            $destination .= '?page=profile';
        } elseif ($action === 'remove_avatar' && $user) {
            $db->prepare('UPDATE portal_profiles SET avatar = NULL, avatar_type = NULL WHERE user_id = ?')
                ->execute([$user['id']]);
            $_SESSION['notice'] = 'Profilbild entfernt.';
            $destination .= '?page=profile';
        } elseif ($action === 'password' && $user) {
            $hash = changeProfilePassword($db, $user, $_POST);
            $db->prepare('DELETE FROM portal_remembered_logins WHERE user_id = ?')->execute([$user['id']]);
            forgetRememberedLogin($db);
            session_regenerate_id(true);
            $_SESSION['credential'] = hash('sha256', $hash);
            $_SESSION['csrf'] = token();
            $_SESSION['notice'] = 'Passwort geändert.';
            $destination .= '?page=profile';
        } elseif (in_array($action, ['client_save', 'client_rotate', 'client_delete'], true) && !empty($user['admin'])) {
            $credentials = $action === 'client_save'
                ? saveConnectedService($db, $_POST)
                : changeConnectedServiceKey($db, $_POST['client_id'] ?? null, $action === 'client_delete');
            unset($_SESSION['pairing']);
            if ($credentials !== null) {
                $_SESSION['pairing'] = $credentials;
            }
            $_SESSION['notice'] = match ($action) {
                'client_delete' => 'Dienst entfernt.',
                'client_rotate' => 'Neuen Kopplungsschlüssel erzeugt.',
                default => 'Dienst gespeichert.',
            };
            $destination .= '?page=system#connected-services';
        } elseif ($action === 'design' && !empty($user['admin'])) {
            saveDesign($db, $_POST, $_FILES['logo'] ?? []);
            $_SESSION['notice'] = 'Design gespeichert.';
            $destination .= '?page=system#design';
        } elseif (in_array($action, ['sso_service', 'sso_remove'], true) && !empty($user['admin'])) {
            $app = $_POST['app'] ?? null;
            if (!is_string($app) || !isset($apps[$app], $config['apps'][$app])) {
                throw new InvalidArgumentException('Ungültiger SSO-Dienst.');
            }
            if ($action === 'sso_service') {
                $db->beginTransaction();
                saveSsoService($db, $app, $_POST);
                $db->commit();
                $_SESSION['notice'] = 'Dienst gespeichert.';
            } else {
                removeSsoService($db, $app);
                $_SESSION['notice'] = 'Dienst entfernt.';
            }
            $destination .= '?page=system#services';
        } elseif (in_array($action, ['service', 'service_delete'], true) && !empty($user['admin'])) {
            saveService($db, $_POST, $action === 'service_delete');
            $_SESSION['notice'] = $action === 'service_delete' ? 'Dienst entfernt.' : 'Dienst gespeichert.';
            $destination .= '?page=system#services';
        } elseif ($action === 'client_access' && !empty($user['admin'])) {
            saveConnectedServiceAccess($db, $_POST);
            $_SESSION['notice'] = 'Kontofreigaben gespeichert.';
            $destination .= '?page=team#service-access';
        } elseif ($action === 'account' && !empty($user['admin'])) {
            $destination .= '?page=team';
            $name = username(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $hash = $password === '' ? null : passwordHash($password);
            $active = isset($_POST['active']) ? 1 : 0;
            $cloud = in_array('production-cloud', $disabledSso, true) ? null : (int) isset($_POST['production-cloud']);
            $db->beginTransaction();
            if (isset($_POST['id'])) {
                $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new DomainException('Ungültiges Konto.', 400);
                }
                $stmt = $db->prepare('UPDATE users SET password = COALESCE(?, password), active = ?,
                    "production-cloud" = COALESCE(?, "production-cloud") WHERE id = ? AND username = ? AND admin = 0');
                $stmt->execute([$hash, $active, $cloud, $id, $name]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('Dieses Konto kann hier nicht bearbeitet werden.', 403);
                }
            } else {
                if ($hash === null) {
                    throw new InvalidArgumentException('Für ein neues Konto ist ein Passwort erforderlich.');
                }
                $stmt = $db->prepare('INSERT INTO users (username, password, active, "production-cloud")
                    VALUES (?, ?, ?, ?) ON CONFLICT(username) DO NOTHING');
                $stmt->execute([$name, $hash, $active, $cloud ?? 0]);
                if ($stmt->rowCount() === 0) {
                    throw new InvalidArgumentException('Der Benutzername ist bereits vergeben.');
                }
            }
            if (isset($id) && !$active) {
                $db->prepare('DELETE FROM portal_remembered_logins WHERE user_id = ?')->execute([$id]);
            }
            $profileId = isset($_POST['id']) ? $id : (int) $db->lastInsertId();
            saveProfile($db, $profileId, array_intersect_key($_POST, ['first_name' => true, 'last_name' => true]));
            $db->commit();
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
        if (isset($request[4])) {
            $code = issueConnectedGrant($db, $request, (int) $user['id']);
            header('Location: ' . withQuery(httpsUrl($request[4]), ['code' => $code, 'state' => $request[1]]), true, 303);
            exit;
        }
        [$app, $state, $challenge] = $request;
        if (!isset($apps[$app], $config['apps'][$app]) || empty($user[$app])) {
            throw new DomainException('Für dieses Konto ist die Anwendung nicht freigeschaltet.', 403);
        }
        $code = token();
        $db->prepare('DELETE FROM grants WHERE expires <= ?')->execute([time()]);
        $grant = $db->prepare('INSERT INTO grants SELECT ?, ?, ?, ?, ?
            WHERE NOT EXISTS (SELECT 1 FROM portal_disabled_sso WHERE app = ?)');
        $grant->execute([hash('sha256', $code), $app, $challenge, $user['id'], time() + 60, $app]);
        if ($grant->rowCount() !== 1) {
            throw new DomainException('Dieser SSO-Dienst ist derzeit deaktiviert.', 403);
        }
        header('Location: ' . withQuery(httpsUrl($config['apps'][$app]['url']), ['code' => $code, 'state' => $state]), true, 303);
        exit;
    }

    if ($user) {
        $connectedCards = connectedServices($db, (int) $user['id']);
        if ($page === 'home' && !empty($user['admin'])) {
            $assignedIds = array_column($connectedCards, 'id');
            $unassignedClients = array_filter(
                connectedServices($db, (int) $user['id'], true),
                static fn (array $client): bool => !in_array($client['id'], $assignedIds, true)
            );
        }
    }
    foreach ($apps as $key => $app) {
        if (!empty($user[$key]) && !in_array($key, $disabledSso, true)) {
            $launchUrl = $ssoServices[$key]['url'] ?? '';
            $links[$key] = httpsUrl($launchUrl !== '' ? $launchUrl : $config['apps'][$key]['url']);
        }
    }
} catch (InvalidArgumentException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(422);
    $error = $exception->getMessage();
} catch (DomainException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    $error = 'Das Portal ist derzeit nicht verfügbar.';
    error_log('Production Portal: ' . get_class($exception));
}
$showSystem = $page === 'system' && !empty($user['admin']);
$showTeam = $page === 'team' && !empty($user['admin']);
$showProfile = $page === 'profile' && $user;
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
$cards = [];
if ($user) {
    foreach ($links as $key => $link) {
        [$name, $description] = $apps[$key];
        $cards[] = ['name' => $ssoServices[$key]['name'] ?? $name,
            'description' => $ssoServices[$key]['description'] ?? $description, 'url' => $link, 'icon' => $serviceIcons[$key] ?? $key];
    }
    foreach ($connectedCards as $service) {
        $cards[] = array_replace($service, ['icon' => $service['icon'] ?: 'website']);
    }
    foreach ($services as $service) {
        $cards[] = $service + ['icon' => $serviceIcons[$service['id']] ?? 'website'];
    }
}
$title = ($design['company_name'] !== '' ? $design['company_name'] . ' · ' : '') . 'Produktionsportal';
?>
<!doctype html>
<html lang="de" data-default-theme="<?= e($design['theme']) ?>" data-bs-theme="<?= $design['theme'] === 'dark' ? 'dark' : 'light' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(match (true) { $showSystem => 'System · ', $showTeam => 'Team · ', $showProfile => 'Mein Profil · ', default => '' } . $title) ?></title>
<script src="theme.js?v=<?= (int) filemtime(__DIR__ . '/theme.js') ?>"></script>
<?php if ($showProfile || $showTeam): ?><script src="account-ui.js" defer></script><?php endif ?>
<?php if ($user): ?><script src="services-menu.js?v=<?= (int) filemtime(__DIR__ . '/services-menu.js') ?>" defer></script><?php endif ?>
<link rel="stylesheet" href="assets/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="portal.css?v=<?= (int) filemtime(__DIR__ . '/portal.css') ?>">
<style nonce="<?= e($styleNonce) ?>">
:root {
    --portal-primary: <?= e($design['primary_color']) ?>;
    --portal-primary-rgb: <?= implode(', ', array_map('hexdec', str_split(substr($design['primary_color'], 1), 2))) ?>;
    --portal-primary-ink: <?= brandInk($design['primary_color']) ?>;
    --portal-header: <?= e($design['header_color']) ?>;
    --portal-header-ink: <?= brandInk($design['header_color']) ?>;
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
                    <a class="nav-link <?= $showTeam ? 'active' : '' ?>" href="?page=team" <?= $showTeam ? 'aria-current="page"' : '' ?>>
                        <svg class="service-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="7" r="3"/><path d="M3 20v-3a6 6 0 0 1 12 0v3M16 4a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 4v3"/></svg>
                        <span>Team</span>
                    </a>
                <?php endif ?>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2 portal-nav-tools">
                <?php if (!empty($user['admin'])): ?>
                    <a class="nav-link px-2 <?= $showSystem ? 'active' : '' ?>" href="?page=system" <?= $showSystem ? 'aria-current="page"' : '' ?>>
                        <svg fill="currentColor" class="service-icon" aria-hidden="true" viewBox="0 0 16 16">
  <path d="M8 4.754a3.246 3.246 0 1 0 0 6.492 3.246 3.246 0 0 0 0-6.492M5.754 8a2.246 2.246 0 1 1 4.492 0 2.246 2.246 0 0 1-4.492 0"/>
  <path d="M9.796 1.343c-.527-1.79-3.065-1.79-3.592 0l-.094.319a.873.873 0 0 1-1.255.52l-.292-.16c-1.64-.892-3.433.902-2.54 2.541l.159.292a.873.873 0 0 1-.52 1.255l-.319.094c-1.79.527-1.79 3.065 0 3.592l.319.094a.873.873 0 0 1 .52 1.255l-.16.292c-.892 1.64.901 3.434 2.541 2.54l.292-.159a.873.873 0 0 1 1.255.52l.094.319c.527 1.79 3.065 1.79 3.592 0l.094-.319a.873.873 0 0 1 1.255-.52l.292.16c1.64.893 3.434-.902 2.54-2.541l-.159-.292a.873.873 0 0 1 .52-1.255l.319-.094c1.79-.527 1.79-3.065 0-3.592l-.319-.094a.873.873 0 0 1-.52-1.255l.16-.292c.893-1.64-.902-3.433-2.541-2.54l-.292.159a.873.873 0 0 1-1.255-.52zm-2.633.283c.246-.835 1.428-.835 1.674 0l.094.319a1.873 1.873 0 0 0 2.693 1.115l.291-.16c.764-.415 1.6.42 1.184 1.185l-.159.292a1.873 1.873 0 0 0 1.116 2.692l.318.094c.835.246.835 1.428 0 1.674l-.319.094a1.873 1.873 0 0 0-1.115 2.693l.16.291c.415.764-.42 1.6-1.185 1.184l-.291-.159a1.873 1.873 0 0 0-2.693 1.116l-.094.318c-.246.835-1.428.835-1.674 0l-.094-.319a1.873 1.873 0 0 0-2.692-1.115l-.292.16c-.764.415-1.6-.42-1.184-1.185l.159-.291A1.873 1.873 0 0 0 1.945 8.93l-.319-.094c-.835-.246-.835-1.428 0-1.674l.319-.094A1.873 1.873 0 0 0 3.06 4.377l-.16-.292c-.415-.764.42-1.6 1.185-1.184l.292.159a1.873 1.873 0 0 0 2.692-1.115z"/>
</svg>
                        <span>System</span>
                    </a>
                <?php endif ?>
                <?php if ($cards): ?>
                    <details class="nav-item dropdown services-menu" data-header-dropdown>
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
                <details class="nav-item dropdown services-menu portal-theme-menu" data-header-dropdown id="personal-theme">
                    <summary class="nav-link dropdown-toggle border-0 bg-transparent px-2" aria-label="Darstellung wählen" title="Darstellung wählen">
                        <span class="portal-theme-icon" data-theme-icon="system" aria-hidden="true"></span>
                    </summary>
                    <ul class="dropdown-menu dropdown-menu-end" aria-label="Darstellung">
                        <?php foreach (['system' => 'System', 'light' => 'Hell', 'dark' => 'Dunkel'] as $mode => $label): ?>
                            <li>
                                <button class="dropdown-item" type="button" data-theme-choice="<?= $mode ?>">
                                    <span class="portal-theme-icon" data-theme-icon="<?= $mode ?>" aria-hidden="true"></span>
                                    <?= $label ?>
                                </button>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </details>
                <a class="nav-link px-2 <?= $showProfile ? 'active' : '' ?>" href="?page=profile" <?= $showProfile ? 'aria-current="page"' : '' ?>>
                    <?php profileAvatar($user); ?><span>Profil</span>
                </a>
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
<main class="container <?= $user && $page === 'home' ? 'portal-overview' : 'portal-container' ?> py-4">
    <?php if ($error): ?><div role="alert" class="alert alert-danger"><?= e($error) ?></div><?php endif ?>
    <?php if ($notice): ?><div role="status" class="alert alert-success"><?= e($notice) ?></div><?php endif ?>
    <?php if (!$user): ?>
        <section class="card shadow-sm mx-auto portal-login">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Anmelden</h1>
                <script src="login-return.js" defer></script>
                <form method="post" action="index.php" class="vstack gap-3">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <input type="hidden" name="return_to" id="login-return" value="<?= e(loginReturnTarget($_POST['return_to'] ?? ('index.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')))) ?>">
                    <label class="form-label mb-0">Benutzername<input class="form-control" name="username" autocomplete="username" maxlength="64" required></label>
                    <label class="form-label mb-0">Passwort<input class="form-control" type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
                    <label class="form-check"><input class="form-check-input" type="checkbox" name="remember" value="1"><span class="form-check-label">Angemeldet bleiben (30 Tage)</span></label>
                    <button class="btn btn-primary align-self-start" type="submit" name="action" value="login">Anmelden</button>
                </form>
            </div>
        </section>
    <?php elseif ($showSystem): ?>
        <?php require dirname(__DIR__) . '/src/system-view.php'; ?>
    <?php elseif ($showTeam): ?>
        <?php require dirname(__DIR__) . '/src/team-view.php'; ?>
    <?php elseif ($showProfile): ?>
        <?php require dirname(__DIR__) . '/src/profile-view.php'; ?>
    <?php else: ?>
        <h1 class="h3">Deine Anwendungen</h1>
        <p class="portal-account mb-4">Hallo <?= e(profileName($user)) ?>!</p>
        <?php if (!$cards && !$error): ?><div class="alert alert-info">Für dein Konto sind noch keine Anwendungen verfügbar.</div><?php endif ?>
        <?php if ($unassignedClients): ?>
            <aside class="alert alert-info">
                <p class="mb-2">Diese Dienste sind im Portal angelegt. Deinem Konto fehlt noch die Freigabe.</p>
                <ul class="mb-0">
                    <?php foreach ($unassignedClients as $client): ?>
                        <li><a class="alert-link" href="?page=team&amp;access=<?= e($client['id']) ?>#service-access"><?= e($client['name']) ?> freigeben</a></li>
                    <?php endforeach ?>
                </ul>
            </aside>
        <?php endif ?>
        <div class="row row-cols-1 row-cols-lg-2 row-cols-xl-3 mb-3 g-4">
            <?php foreach ($cards as $card): ?>
                <div class="col">
                    <a class="card portal-service h-100" href="<?= e($card['url']) ?>" target="_blank" rel="noopener noreferrer">
                        <div class="card-body">
                            <h2 class="card-title h5 text-break" dir="auto">
                                <?php serviceIcon($card['icon']); ?>
                                <span class="portal-service-title"><?= e($card['name']) ?></span>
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
