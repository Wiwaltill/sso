<?php
declare(strict_types=1);

namespace ProductionPortal;

function installationConfig(array $input): array
{
    $config = require dirname(__DIR__) . '/config.example.php';
    foreach (['portal_url', 'stromplaner', 'production-cloud'] as $key) {
        $value = $input[$key] ?? null;
        try {
            if (!is_string($value) || strlen($value) > 2048) {
                throw new \RuntimeException();
            }
            $url = httpsUrl(trim($value));
            $query = [];
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            if (array_intersect(['app', 'state', 'challenge', 'code', 'error'], array_keys($query))) {
                throw new \RuntimeException();
            }
        } catch (\RuntimeException) {
            throw new \InvalidArgumentException('Prüfe die HTTPS-Adresse für ' . $key . '.');
        }
        if ($key === 'portal_url') {
            $config[$key] = $url;
        } else {
            $config['apps'][$key]['url'] = $url;
        }
    }
    return $config;
}

function installationPrerequisites(string $root): array
{
    return [
        'PHP 8.2 oder neuer' => PHP_VERSION_ID >= 80200,
        'PDO SQLite (SQLite ab 3.35)' => extension_loaded('pdo_sqlite')
            && version_compare((string) (new \PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn(), '3.35', '>='),
        'Privates Portalverzeichnis für PHP beschreibbar' => is_writable($root),
    ];
}

function saveInstallation(string $destination, array $config): void
{
    $temporary = tempnam(dirname($destination), '.portal-setup-');
    if ($temporary === false) {
        throw new \RuntimeException('Temporäre Datei konnte nicht erstellt werden.');
    }
    try {
        $php = "<?php\nreturn " . var_export($config, true) . ";\n";
        if (!chmod($temporary, 0600) || file_put_contents($temporary, $php) !== strlen($php)) {
            throw new \RuntimeException('Konfiguration konnte nicht vollständig geschrieben werden.');
        }
        // An atomic hard link publishes the complete file without replacing an existing configuration.
        if (@link($temporary, $destination)) {
            return;
        }
        clearstatcache(true, $destination);
        if (file_exists($destination) || is_link($destination)) {
            return;
        }
        throw new \RuntimeException('Konfiguration konnte nicht veröffentlicht werden.');
    } finally {
        unlink($temporary);
    }
}
