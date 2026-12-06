<?php
declare(strict_types=1);

namespace ProductionPortal;

function installationConfig(array $input): array
{
    $fields = [
        'issuer' => 'Auth0-Issuer',
        'client_id' => 'Client-ID',
        'client_secret' => 'Client-Secret',
        'redirect_uri' => 'Portal-Callback',
        'stromplaner' => 'Stromplaner-URL',
        'production-cloud' => 'Production-Cloud-URL',
    ];
    $data = [];
    foreach ($fields as $key => $label) {
        $value = $input[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || strlen($value) > 2048) {
            throw new \InvalidArgumentException($label . ' fehlt oder ist zu lang.');
        }
        $data[$key] = trim($value);
    }
    foreach (['issuer', 'redirect_uri', 'stromplaner', 'production-cloud'] as $key) {
        try {
            httpsUrl($data[$key]);
        } catch (\RuntimeException) {
            throw new \InvalidArgumentException($fields[$key] . ' muss eine vollständige HTTPS-Adresse sein.');
        }
    }

    $issuer = parse_url($data['issuer']);
    if (($issuer['path'] ?? '/') !== '/' || isset($issuer['query'])) {
        throw new \InvalidArgumentException('Verwende als Auth0-Issuer die Tenant-Domain mit abschließendem Schrägstrich.');
    }
    $callback = parse_url($data['redirect_uri']);
    if (!str_ends_with($callback['path'] ?? '', '/index.php') || ($callback['query'] ?? '') !== 'action=login') {
        throw new \InvalidArgumentException('Der Portal-Callback muss auf /index.php?action=login enden.');
    }

    $config = require dirname(__DIR__) . '/config.example.php';
    $config['issuer'] = rtrim($data['issuer'], '/') . '/';
    $config['client_id'] = $data['client_id'];
    $config['client_secret'] = $data['client_secret'];
    $config['redirect_uri'] = $data['redirect_uri'];
    foreach (['stromplaner', 'production-cloud'] as $key) {
        $config['apps'][$key]['url'] = $data[$key];
    }
    return $config;
}

function installationPrerequisites(string $root): array
{
    return [
        'PHP 8.2 oder neuer' => PHP_VERSION_ID >= 80200,
        'PHP-Erweiterung cURL' => extension_loaded('curl'),
        'PHP-Erweiterung OpenSSL' => extension_loaded('openssl'),
        'Portalverzeichnis für PHP beschreibbar' => is_writable($root),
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
