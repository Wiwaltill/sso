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
    initializeLinkServiceAccess($db);
    $db->exec("CREATE TABLE IF NOT EXISTS portal_sso_services (
        app TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT NOT NULL, url TEXT NOT NULL
    )");
    $db->exec('CREATE TABLE IF NOT EXISTS portal_disabled_sso (app TEXT PRIMARY KEY NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_service_icons (service TEXT PRIMARY KEY NOT NULL, icon TEXT NOT NULL)');
    $row = $db->query('SELECT design, logo_type FROM portal_design WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    return [
        'design' => ($row ? json_decode($row['design'], true, flags: JSON_THROW_ON_ERROR) : []) + defaultDesign(),
        'has_logo' => !empty($row['logo_type']),
        'service_icons' => $db->query('SELECT service, icon FROM portal_service_icons')->fetchAll(PDO::FETCH_KEY_PAIR),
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
    initializeLinkServiceAccess($db);
    $initialUsers=!$delete&&isset($input['initial_access_present'])?initialServiceUsers($db,$input):null;
    $db->beginTransaction();
    try {
        if ($delete) {
            $db->prepare('DELETE FROM portal_services WHERE id = ?')->execute([$id]);
            $db->prepare('DELETE FROM portal_service_users WHERE service_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM portal_service_icons WHERE service = ?')->execute([(string) $id]);
        } else {
            [$name, $description, $url] = serviceFields($input);
            if ($id) {
                $stmt = $db->prepare('UPDATE portal_services SET name = ?, description = ?, url = ? WHERE id = ?');
                $stmt->execute([$name, $description, $url, $id]);
                if ($stmt->rowCount() !== 1) {
                    throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
                }
            } else {
                $db->prepare('INSERT INTO portal_services (name, description, url) VALUES (?, ?, ?)')
                    ->execute([$name, $description, $url]);
                $id = $db->lastInsertId();
            }
            saveServiceIcon($db, (string) $id, $input);
            if($initialUsers!==null)saveLinkServiceAccess($db,['service_id'=>(string)$id,'users'=>array_map('strval',$initialUsers)],false);
        }
        $db->commit();
    } catch (\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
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
    $stmt = $db->prepare('INSERT INTO portal_sso_services (app, name, description, url)
        SELECT ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM portal_disabled_sso WHERE app = ?)
        ON CONFLICT(app) DO UPDATE SET name = excluded.name, description = excluded.description, url = excluded.url');
    $stmt->execute([$app, $name, $description, $url, $app]);
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
    }
    saveServiceIcon($db, $app, $input);
}

function removeSsoService(PDO $db, string $app): void
{
    $db->beginTransaction();
    $db->prepare('INSERT INTO portal_disabled_sso (app) VALUES (?) ON CONFLICT(app) DO NOTHING')->execute([$app]);
    $db->prepare('DELETE FROM portal_sso_services WHERE app = ?')->execute([$app]);
    $db->prepare('DELETE FROM portal_service_icons WHERE service = ?')->execute([$app]);
    $db->prepare('DELETE FROM grants WHERE app = ?')->execute([$app]);
    $db->commit();
}

function serviceIconOptions(): array
{
    return [
        'globe' => ['Webseite', 0xf3ee, 'globe'],
        'bolt' => ['Blitz', 0xf46c, 'lightning-charge-fill'],
        'cloud' => ['Cloud', 0xf29e, 'cloud-fill'],
        'users' => ['Team', 0xf4cf, 'people-fill'],
        'calendar' => ['Kalender', 0xf20f, 'calendar3-fill'],
        'folder' => ['Ordner', 0xf3d1, 'folder-fill'],
        'film' => ['Film', 0xf3c3, 'film'],
        'music' => ['Musik', 0xf49e, 'music-note-beamed'],
        'lightbulb' => ['Licht', 0xf468, 'lightbulb-fill'],
        'microphone' => ['Mikrofon', 0xf48d, 'mic-fill'],
        'plug' => ['Stecker', 0xf4f6, 'plug-fill'],
        'server' => ['Server', 0xf52c, 'server'],
        'toolbox' => ['Werkzeug', 0xf5db, 'tools'],
        'tv' => ['Bildschirm', 0xf5ec, 'tv-fill'],
        'school' => ['Gebäude', 0xf876, 'building-fill'],
        'exclamation-triangle' => ['Hinweis', 0xf33a, 'exclamation-triangle-fill'],
        'box' => ['Paket', 0xf7d3, 'box-seam-fill'],
    ];
}

function saveServiceIcon(PDO $db, string $service, array $input): void
{
    $icon = $input['icon'] ?? '';
    if (!is_string($icon) || ($icon !== '' && !isset(serviceIconOptions()[$icon]))) {
        throw new InvalidArgumentException('Bitte ein verfügbares Dienstsymbol auswählen.');
    }
    if ($icon === '') {
        $db->prepare('DELETE FROM portal_service_icons WHERE service = ?')->execute([$service]);
    } else {
        $db->prepare('INSERT INTO portal_service_icons (service, icon) VALUES (?, ?)
            ON CONFLICT(service) DO UPDATE SET icon = excluded.icon')->execute([$service, $icon]);
    }
}

function brandInk(string $color): string
{
    [$r, $g, $b] = array_map(static function (string $hex): float {
        $channel = hexdec($hex) / 255;
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }, str_split(substr($color, 1), 2));
    return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) >= 4.5 ? '#ffffff' : '#111111';
}

function serviceOrder(PDO $db): array
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_service_order (service TEXT PRIMARY KEY NOT NULL, position INTEGER NOT NULL)');
    return $db->query('SELECT service, position FROM portal_service_order')->fetchAll(PDO::FETCH_KEY_PAIR);
}
function sortServiceItems(PDO $db, array $items): array
{
    $order=serviceOrder($db);
    // PHP's stable sort preserves the existing order until an admin explicitly changes it.
    usort($items, static fn(array $a,array $b): int => ($order[$a['order_key']]??PHP_INT_MAX)<=>($order[$b['order_key']]??PHP_INT_MAX));
    return $items;
}
function serviceOrderCatalog(PDO $db, array $apps, array $config): array
{
    $settings=portalSettings($db);$items=[];
    foreach($apps as $key=>[$name,$description]) {
        if(!isset($config['apps'][$key])||in_array($key,$settings['disabled_sso'],true))continue;
        $items[]=['order_key'=>'sso:'.$key,'name'=>$settings['sso_services'][$key]['name']??$name,'icon'=>$settings['service_icons'][$key]??'cloud'];
    }
    foreach(connectedServices($db,0,true) as $service)$items[]=['order_key'=>'client:'.$service['id'],'name'=>$service['name'],'icon'=>$service['icon']?:'website'];
    foreach($settings['services'] as $service)$items[]=['order_key'=>'link:'.$service['id'],'name'=>$service['name'],'icon'=>$settings['service_icons'][$service['id']]??'website'];
    return sortServiceItems($db,$items);
}
function saveServiceOrder(PDO $db, mixed $raw, array $apps, array $config): void
{
    if(!is_string($raw)||strlen($raw)>131072)throw new InvalidArgumentException('Ungültige Dienstreihenfolge.');
    try{$ids=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new InvalidArgumentException('Ungültige Dienstreihenfolge.');}
    if(!is_array($ids)||!array_is_list($ids)||count($ids)>1000)throw new InvalidArgumentException('Ungültige Dienstreihenfolge.');
    foreach($ids as $id)if(!is_string($id))throw new InvalidArgumentException('Ungültige Dienstreihenfolge.');
    if(count(array_unique($ids))!==count($ids))throw new InvalidArgumentException('Ein Dienst ist mehrfach enthalten.');
    serviceOrder($db);
    $db->beginTransaction();
    try{
        $current=array_column(serviceOrderCatalog($db,$apps,$config),'order_key');
        if(count($current)!==count($ids)||array_diff($current,$ids)||array_diff($ids,$current))throw new InvalidArgumentException('Die Dienstliste wurde inzwischen geändert. Bitte neu laden und erneut sortieren.');
        $db->exec('DELETE FROM portal_service_order');
        $insert=$db->prepare('INSERT INTO portal_service_order (service,position) VALUES (?,?)');
        foreach($ids as $position=>$id)$insert->execute([$id,$position]);
        $db->commit();
    }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function initializeLinkServiceAccess(PDO $db): void
{
    $exists=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='portal_service_users'")->fetchColumn();
    if($exists)return;
    $own=!$db->inTransaction();if($own)$db->beginTransaction();
    try{
        if($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='portal_service_users'")->fetchColumn()){if($own)$db->commit();return;}
        $db->exec('CREATE TABLE IF NOT EXISTS portal_service_users (service_id INTEGER NOT NULL,user_id INTEGER NOT NULL,PRIMARY KEY(service_id,user_id))');
        // Preserve visibility of old link services once; new services/accounts require explicit grants.
        $db->exec('INSERT OR IGNORE INTO portal_service_users SELECT s.id,u.id FROM portal_services s CROSS JOIN users u WHERE u.active=1');
        if($own)$db->commit();
    }catch(\Throwable $e){if($own&&$db->inTransaction())$db->rollBack();throw $e;}
}
function linkServicesForUser(PDO $db,int $id): array
{
    initializeLinkServiceAccess($db);
    $stmt=$db->prepare('SELECT s.* FROM portal_services s JOIN portal_service_users a ON s.id=a.service_id JOIN users u ON u.id=a.user_id WHERE u.id=? AND u.active=1 ORDER BY s.id');
    $stmt->execute([$id]);return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function saveLinkServiceAccess(PDO $db,array $input,bool $transaction=true): void
{
    $id=filter_var($input['service_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$users=$input['users']??[];
    if(!$id||!is_array($users)||count($users)>1000)throw new InvalidArgumentException('Ungültige Dienstfreigaben.');
    foreach($users as $user)if(!is_string($user)||!ctype_digit($user)||(int)$user<1)throw new InvalidArgumentException('Ungültige Kontofreigaben.');
    initializeLinkServiceAccess($db);if($transaction)$db->beginTransaction();
    try{
        $stmt=$db->prepare('SELECT 1 FROM portal_services WHERE id=?');$stmt->execute([$id]);
        if(!$stmt->fetchColumn())throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');$stmt->closeCursor();
        $users=array_values(array_unique($users));
        if($users){$stmt=$db->prepare('SELECT COUNT(*) FROM users WHERE active=1 AND id IN ('.implode(',',array_fill(0,count($users),'?')).')');$stmt->execute($users);if((int)$stmt->fetchColumn()!==count($users))throw new InvalidArgumentException('Ein ausgewähltes Konto ist nicht mehr aktiv. Bitte neu laden.');$stmt->closeCursor();}
        $db->prepare('DELETE FROM portal_service_users WHERE service_id=? AND user_id IN (SELECT id FROM users WHERE active=1)')->execute([$id]);
        $stmt=$db->prepare('INSERT OR IGNORE INTO portal_service_users (service_id,user_id) VALUES (?,?)');
        foreach($users as $user)$stmt->execute([$id,(int)$user]);
        if($transaction)$db->commit();
    }catch(\Throwable $e){if($transaction&&$db->inTransaction())$db->rollBack();throw $e;}
}
// Runs inside the account transaction, alongside role/profile/SSO grants.
function saveAccountLinkServices(PDO $db,int $id,mixed $links): void
{
    if(!is_array($links)||count($links)>1000)throw new InvalidArgumentException('Ungültige Link-Dienstfreigaben.');
    $known=array_map('strval',$db->query('SELECT id FROM portal_services')->fetchAll(PDO::FETCH_COLUMN));
    foreach($links as $link)if(!is_string($link)||!in_array($link,$known,true))throw new InvalidArgumentException('Ein Link-Dienst ist nicht mehr verfügbar. Bitte neu laden.');
    initializeLinkServiceAccess($db);
    $db->prepare('DELETE FROM portal_service_users WHERE user_id=?')->execute([$id]);
    $stmt=$db->prepare('INSERT INTO portal_service_users (service_id,user_id) VALUES (?,?)');
    foreach(array_unique($links) as $link)$stmt->execute([(int)$link,$id]);
}

function initialServiceUsers(PDO $db,array $input): array
{
    if(!isset($input['initial_access_present']))return [];
    $users=$input['initial_users']??[];
    if(!is_array($users)||count($users)>1000)throw new InvalidArgumentException('Ungültige Kontofreigaben.');
    foreach($users as $user)if(!is_string($user)||!ctype_digit($user)||(int)$user<1)throw new InvalidArgumentException('Ungültige Kontofreigaben.');
    $users=array_values(array_unique(array_map('intval',$users)));
    if($users){$stmt=$db->prepare('SELECT COUNT(*) FROM users WHERE active=1 AND id IN ('.implode(',',array_fill(0,count($users),'?')).')');$stmt->execute($users);if((int)$stmt->fetchColumn()!==count($users))throw new InvalidArgumentException('Ein ausgewähltes Konto ist nicht mehr aktiv. Bitte neu laden.');}
    return $users;
}
