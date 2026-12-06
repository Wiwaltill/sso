<?php
declare(strict_types=1);

namespace ProductionPortal;

use InvalidArgumentException;
use PDO;

function defaultDesign(): array
{
    return ['company_name' => '', 'primary_color' => '#0d6efd', 'header_color' => '#0d6efd', 'theme' => 'system'];
}

function portalSettings(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS portal_design (
        id INTEGER PRIMARY KEY CHECK (id = 1), design TEXT NOT NULL, logo BLOB, logo_type TEXT
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_services (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, description TEXT NOT NULL, url TEXT NOT NULL
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS portal_sso_services (
        app TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT NOT NULL, url TEXT NOT NULL
    )");
    $db->exec('CREATE TABLE IF NOT EXISTS portal_disabled_sso (app TEXT PRIMARY KEY NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_sso_callbacks (app TEXT PRIMARY KEY NOT NULL, url TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_integration_keys (app TEXT PRIMARY KEY NOT NULL, secret_hash TEXT NOT NULL)');
    $row = $db->query('SELECT design, logo_type FROM portal_design WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    return [
        'design' => ($row ? json_decode($row['design'], true, flags: JSON_THROW_ON_ERROR) : []) + defaultDesign(),
        'has_logo' => !empty($row['logo_type']),
        'sso_callbacks' => $db->query('SELECT app, url FROM portal_sso_callbacks')->fetchAll(PDO::FETCH_KEY_PAIR),
        'disabled_sso' => $db->query('SELECT app FROM portal_disabled_sso')->fetchAll(PDO::FETCH_COLUMN),
        'sso_services' => $db->query('SELECT app, name, description, url FROM portal_sso_services')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC),
        'services' => $db->query('SELECT * FROM portal_services ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    ];
}

function settingsText(array $input, string $key, int $max): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) || strlen($value) > $max * 4 || !preg_match('/\A[^\x00-\x1f\x7f]*\z/u', $value)
        || preg_match_all('/./us', $value) > $max) {
        throw new InvalidArgumentException('Bitte prüfe die Länge und Eingabe in den Textfeldern.');
    }
    return trim($value);
}

function uploadedImage(array $upload, string $label): array
{
    $imageBytes = null;
    $type = null;
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ($upload['error'] !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null)
            || !is_uploaded_file($upload['tmp_name']) || ($upload['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new InvalidArgumentException($label . ' konnte nicht hochgeladen werden. Die Datei darf maximal 5 MB groß sein.');
        }
        $image = @getimagesize($upload['tmp_name']);
        $type = $image['mime'] ?? null;
        if (!in_array($type, ['image/png', 'image/jpeg', 'image/webp'], true)
            || $image[0] < 1 || $image[1] < 1 || $image[0] * $image[1] > 40000000) {
            throw new InvalidArgumentException('Bitte ein gültiges PNG-, JPG- oder WebP-Logo mit maximal 40 Megapixeln auswählen.');
        }
        $imageBytes = file_get_contents($upload['tmp_name']);
        if ($imageBytes === false) {
            throw new \RuntimeException($label . ' konnte nicht gelesen werden.');
        }
    }

    return [$imageBytes, $type];
}

function saveDesign(PDO $db, array $input, array $upload): void
{
    $design = ['company_name' => settingsText($input, 'company_name', 120)];
    foreach (['primary_color', 'header_color'] as $key) {
        $color = $input[$key] ?? null;
        if (!is_string($color) || !preg_match('/\A#[0-9a-f]{6}\z/i', $color)) {
            throw new InvalidArgumentException('Bitte einen gültigen Hex-Farbcode wählen.');
        }
        $design[$key] = strtolower($color);
    }
    $design['theme'] = $input['theme'] ?? null;
    if (!in_array($design['theme'], ['system', 'light', 'dark'], true)) {
        throw new InvalidArgumentException('Bitte eine gültige Darstellung wählen.');
    }

    [$logo, $type] = uploadedImage($upload, 'Logo');

    $stmt = $db->prepare('INSERT INTO portal_design (id, design, logo, logo_type) VALUES (1, ?, ?, ?)
        ON CONFLICT(id) DO UPDATE SET design = excluded.design,
        logo = CASE WHEN ? THEN excluded.logo ELSE portal_design.logo END,
        logo_type = CASE WHEN ? THEN excluded.logo_type ELSE portal_design.logo_type END');
    $replaceLogo = $logo !== null || isset($input['remove_logo']);
    $stmt->bindValue(1, json_encode($design, JSON_THROW_ON_ERROR));
    $stmt->bindValue(2, $logo, $logo === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
    $stmt->bindValue(3, $type);
    $stmt->bindValue(4, $replaceLogo, PDO::PARAM_BOOL);
    $stmt->bindValue(5, $replaceLogo, PDO::PARAM_BOOL);
    $stmt->execute();
}

function saveService(PDO $db, array $input, bool $delete): void
{
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id && ($delete || isset($input['id']))) {
        throw new InvalidArgumentException('Ungültiger Dienst.');
    }
    if ($delete) {
        $db->prepare('DELETE FROM portal_services WHERE id = ?')->execute([$id]);
        return;
    }
    [$name, $description, $url] = serviceFields($input);
    if ($id) {
        $db->prepare('UPDATE portal_services SET name = ?, description = ?, url = ? WHERE id = ?')
            ->execute([$name, $description, $url, $id]);
    } else {
        $db->prepare('INSERT INTO portal_services (name, description, url) VALUES (?, ?, ?)')
            ->execute([$name, $description, $url]);
    }
}

function serviceFields(array $input, bool $optionalUrl = false): array
{
    $name = settingsText($input, 'name', 80);
    $description = settingsText($input, 'description', 240);
    $url = settingsText($input, 'url', 2048);
    if ($name === '') {
        throw new InvalidArgumentException('Bitte einen Namen für den Dienst eingeben.');
    }
    if ($url !== '' || !$optionalUrl) {
        try {
            $url = httpsUrl($url);
        } catch (\RuntimeException) {
            throw new InvalidArgumentException('Bitte eine gültige HTTPS-Adresse ohne Zugangsdaten oder Fragment eingeben.');
        }
    }
    return [$name, $description, $url];
}

function saveSsoService(PDO $db, string $app, array $input): void
{
    [$name, $description, $url] = serviceFields($input, true);
    $stmt = $db->prepare('INSERT INTO portal_sso_services (app, name, description, url) VALUES (?, ?, ?, ?)
        ON CONFLICT(app) DO UPDATE SET name = excluded.name, description = excluded.description, url = excluded.url');
    $stmt->execute([$app, $name, $description, $url]);
}

function saveSsoCallback(PDO $db, string $app, mixed $value): void
{
    if (!is_string($value) || strlen($value) > 2048) {
        throw new InvalidArgumentException('Bitte die HTTPS-Rücksprungadresse prüfen.');
    }
    try {
        $url = httpsUrl(trim($value));
        if (parse_url($url, PHP_URL_QUERY) !== null) {
            throw new \RuntimeException();
        }
    } catch (\RuntimeException) {
        throw new InvalidArgumentException('Bitte eine HTTPS-Rücksprungadresse ohne URL-Parameter eingeben.');
    }
    $stmt = $db->prepare('INSERT INTO portal_sso_callbacks (app, url) VALUES (?, ?)
        ON CONFLICT(app) DO UPDATE SET url = excluded.url');
    $stmt->execute([$app, $url]);
}

function setSsoServiceAvailability(PDO $db, string $app, bool $enabled): void
{
    if ($enabled) {
        $db->prepare('DELETE FROM portal_disabled_sso WHERE app = ?')->execute([$app]);
        return;
    }
    $db->beginTransaction();
    $db->prepare('INSERT INTO portal_disabled_sso (app) VALUES (?) ON CONFLICT(app) DO NOTHING')->execute([$app]);
    $db->prepare('DELETE FROM grants WHERE app = ?')->execute([$app]);
    $db->commit();
}

function brandInk(string $color): string
{
    [$r, $g, $b] = array_map(static function (string $hex): float {
        $channel = hexdec($hex) / 255;
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }, str_split(substr($color, 1), 2));
    return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) >= 4.5 ? '#ffffff' : '#111111';
}
