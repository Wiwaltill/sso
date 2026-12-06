<?php
declare(strict_types=1);

use function ProductionPortal\{httpsUrl, identity};

require dirname(__DIR__) . '/src/oidc.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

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
$configured = false;
$error = null;
$links = [];
try {
    $file = dirname(__DIR__) . '/config.local.php';
    $configured = is_file($file);
    $config = $configured ? require $file : [];
    if (($_SESSION['portal_user']['expires'] ?? 0) <= time()) {
        unset($_SESSION['portal_user']);
    }

    if (($_GET['action'] ?? '') === 'login' && $configured) {
        $claims = identity($config);
        session_regenerate_id(true);
        $_SESSION['portal_user'] = [
            'name' => is_string($claims->name ?? null) ? $claims->name : '',
            'groups' => is_array($claims->portal_groups ?? null) ? $claims->portal_groups : [],
            'expires' => min((int) $claims->exp, time() + 1800),
        ];
        $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
        header('Location: index.php', true, 303);
        exit;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $csrf = $_POST['csrf'] ?? null;
        if (!is_string($csrf) || !isset($_SESSION['logout_csrf']) || !hash_equals($_SESSION['logout_csrf'], $csrf)) {
            throw new DomainException('Bitte lade das Portal neu und versuche es erneut.', 403);
        }
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: index.php', true, 303);
        exit;
    }
    foreach ($apps as $key => $app) {
        $entry = $config['apps'][$key] ?? [];
        if (isset($entry['url'], $entry['group']) && in_array($entry['group'], $_SESSION['portal_user']['groups'] ?? [], true)) {
            $links[$key] = httpsUrl($entry['url']);
        }
    }
} catch (DomainException $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(500);
    $error = 'Das Portal ist derzeit nicht verfügbar.';
    error_log('Production Portal: ' . get_class($exception));
}

$user = $_SESSION['portal_user'] ?? null;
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
            <input type="hidden" name="csrf" value="<?= e($_SESSION['logout_csrf']) ?>">
            <button type="submit">Vom Portal abmelden</button>
        </form>
    <?php endif ?>
</header>
<main class="shell">
    <h1><?= $user ? 'Deine Anwendungen' : 'Anmelden' ?></h1>
    <?php if ($error): ?><p role="alert" class="notice"><?= e($error) ?></p><?php endif ?>
    <?php if (!$configured): ?>
        <p class="notice">Das Portal wird noch eingerichtet.</p>
    <?php elseif (!$user): ?>
        <p>Öffne Stromplaner und Production Cloud mit deinem zentralen Konto.</p>
        <a class="primary" href="index.php?action=login">Zentral anmelden <span aria-hidden="true">→</span></a>
    <?php else: ?>
        <?php if ($user['name'] !== ''): ?><p>Angemeldet als <?= e($user['name']) ?></p><?php endif ?>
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
</main>
</body>
</html>
