<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
if (empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS']) === 'off') { http_response_code(403); exit('Bitte HTTPS verwenden.'); }

use function ProductionPortal\{httpsUrl, portalDb, portalUser, token, validToken, withQuery, username, passwordHash, defaultDesign, portalSettings, saveDesign, saveService, saveSsoService, removeSsoService, serviceIconOptions, brandInk, initializeProfiles, profileFields, saveProfile, changeProfilePassword};
use function ProductionPortal\{initializeConnectedServices, connectedServices, saveConnectedService, saveConnectedServiceAccess, changeConnectedServiceKey, connectedServiceCallback, issueConnectedGrant, connectedApi};

use function ProductionPortal\{initializeRememberedLogins, rememberedAccount, rememberLogin, forgetRememberedLogin, loginReturnTarget};

use function ProductionPortal\{initializeEmail, accountEmail, saveAccountEmail, emailAddress, mailSettings, saveMailSettings, sendPortalEmail, deliverPasswordLink, allowEmailRequest};

require_once dirname(__DIR__) . '/src/portal-updater/maintenance.php';
PortalSuiteUpdater\maintenance(dirname(__DIR__).'/.portal-updater', (in_array($_GET['page']??'', ['updates','logout'],true) || in_array($_POST['action']??'', ['login','logout'],true)), 'index.php?page=updates');
require dirname(__DIR__) . '/src/local.php';
require dirname(__DIR__) . '/src/auth.php';
require dirname(__DIR__) . '/src/sessions.php';
require dirname(__DIR__) . '/src/mfa.php';
require dirname(__DIR__) . '/src/email.php';
require dirname(__DIR__) . '/src/settings.php';
require dirname(__DIR__) . '/src/profile.php';
require dirname(__DIR__) . '/src/team.php';
require dirname(__DIR__) . '/src/connected-services.php';
require dirname(__DIR__) . '/src/connected-api.php';
require_once dirname(__DIR__).'/src/saml-logout-flow.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$styleNonce = base64_encode(random_bytes(18));
header("Content-Security-Policy: style-src 'self' 'nonce-$styleNonce'; img-src 'self' blob: data:; default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

$async = ($_SERVER['HTTP_X_PORTAL_ASYNC'] ?? '') === '1' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
function asyncReply(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

$file = dirname(__DIR__) . '/config.local.php';
if (!file_exists($file) && !is_link($file)) {
    header('Location: install.php', true, 303);
    exit;
}

if (isset($_GET['api'])) {
    connectedApi(dirname(__DIR__), $file, $_GET['api']);
}

if(PHP_SAPI!=='cli' && is_file(dirname(__DIR__).'/src/portal-updater'.'/cleanup.php') && is_file(dirname(__DIR__).'/src/portal-updater'.'/program-files.php'))try{
    require_once dirname(__DIR__).'/src/portal-updater'.'/cleanup.php';
    \PortalSuiteMaintenance\Cleanup::register(['root'=>dirname(__DIR__),'webroot'=>__DIR__,'state'=>dirname(__DIR__).'/.portal-updater','protected_roots'=>[]]);
}catch(\Throwable $ignored){}

register_shutdown_function(static function()use($file){
    if(!file_exists($file))return;
    try{$cfg=require $file;$db=portalDb(dirname(__DIR__));if($db->inTransaction())return;ProductionPortal\dispatchConnectedNotifications($db,httpsUrl($cfg['portal_url']));}catch(Throwable $e){}
});

if(($_GET['saml']??'')==='slo'&&($_SERVER['REQUEST_METHOD']??'')==='POST'){
    $cfg=require $file;$issuer=ProductionPortal\httpsUrl($cfg['portal_url']);$parts=parse_url($issuer);
    $origin='https://'.strtolower($parts['host']).(isset($parts['port'])?':'.$parts['port']:'');
    $sameOrigin=($_SERVER['HTTP_ORIGIN']??'')===$origin||($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='same-origin';
    if(($_POST['portal_slo_bridge']??'')==='1'&&!$sameOrigin){http_response_code(403);exit('Die Abmeldung benötigt einen Aufruf innerhalb des Portals.');}
    if(($_POST['portal_slo_bridge']??'')!=='1'){
        $field=isset($_POST['SAMLRequest'])?'SAMLRequest':'SAMLResponse';$value=$_POST[$field]??null;$relay=$_POST['RelayState']??'';
        if(!is_string($value)||strlen($value)>100000||!is_string($relay)||strlen($relay)>2048){http_response_code(400);exit('Ungültige SAML-Abmeldung.');}
        ProductionPortal\samlLogoutPostPage(ProductionPortal\withQuery($issuer,['saml'=>'slo']),$field,$value,$relay,true);
    }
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
    $name = serviceIconOptions()[$icon][2] ?? 'globe';
    echo '<i class="bi bi-' . e($name) . ' service-icon" aria-hidden="true"></i>';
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
$serviceFailureExpired = false;
$links = [];
$user = null;
$accounts = [];
$design = defaultDesign();
$services = [];
$connectedCards = [];
$unassignedClients = [];
$visibleLinkServices = [];
$linkAccess = [];
$accessServices = [];
$managedClients = [];
$pairingUsers = [];
$clientAccess = [];
$serviceRoles = ['enabled'=>[], 'catalog'=>[], 'assignments'=>[]];
$ssoServices = [];
$disabledSso = [];
$serviceIcons = [];
$hasLogo = false;
$requestedPage = $_GET['page'] ?? '';
$page = in_array($requestedPage, ['system', 'team', 'profile', 'updates', 'logout','pairing'], true) ? $requestedPage : 'home';
if(($_SERVER['REQUEST_METHOD']??'')==='GET' && isset($_GET['login']))unset($_SESSION['signed_out']);
$_SESSION['csrf'] ??= token();

try {
    $config = require $file;
    if (!isset($config['portal_url'])) {
        throw new DomainException('Die Konfiguration stammt aus einer älteren Installation. Siehe README zur Umstellung.', 503);
    }
    $db = portalDb(dirname(__DIR__));
    initializeRememberedLogins($db);
    ProductionPortal\initializeSessions($db);
    ProductionPortal\initializeMfa($db);
    ProductionPortal\initializeTeam($db);
    initializeEmail($db);
    initializeProfiles($db);
    if (($_SESSION['expires'] ?? 0) > time()) {
        $user = portalUser($db, $_SESSION['user_id']);
        if (!$user || !hash_equals($_SESSION['credential'] ?? '', hash('sha256', $user['password']))
            || !ProductionPortal\validPortalSession($db,$user)) {
            unset($_SESSION['user_id'], $_SESSION['expires'], $_SESSION['credential']);
            $user = null;
        }
    }
    if (!$user && ($user = rememberedAccount($db))) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['expires'] = time() + 1800;
        $_SESSION['credential'] = hash('sha256', $user['password']);
        ProductionPortal\restorePortalSession($db,$user);
    }
    if ($user) {
        $user['email'] = accountEmail($db, (int) $user['id']);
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
    if(in_array($_GET['saml']??'', ['slo','logout'],true))ProductionPortal\handleSamlLogout($db,httpsUrl($config['portal_url']),$user,$design,$hasLogo,$styleNonce);
    if(($_GET['pair']??'')==='start'){
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET')throw new DomainException('Die Einrichtungsanfrage benötigt GET.',405);
        $pending=ProductionPortal\pairingRequest($_GET);$handle=token();unset($_SESSION['request'],$_SESSION['signed_out']);
        $_SESSION['service_pairings']=array_filter($_SESSION['service_pairings']??[],static fn($p)=>($p['expires']??0)>time());
        $_SESSION['service_pairings'][$handle]=$pending;$_SESSION['service_pairings']=array_slice($_SESSION['service_pairings'],-5,null,true);
        header('Location: '.withQuery('index.php',['page'=>'pairing','handle'=>$handle]),true,303);exit;
    }
    if (($_GET['saml']??'')==='metadata') {
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET')throw new DomainException('Metadaten erfordern GET.',405);
        header('Content-Type: application/samlmetadata+xml; charset=utf-8');
        echo ProductionPortal\samlMetadata($db,httpsUrl($config['portal_url'])); exit;
    }
    if (($_GET['saml']??'')==='sso' && isset($_GET['SAMLRequest'])) {
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET')throw new DomainException('SAML-Einstieg erfordert GET.',405);
        unset($_SESSION['request']);
        $samlRequest=ProductionPortal\samlRequest($db,httpsUrl($config['portal_url']),$_GET);
        $handle=token();
        $pending=array_filter($_SESSION['saml_requests']??[],static fn($r)=>is_array($r)&&($r['expires']??0)>time());
        $pending[$handle]=$samlRequest;
        $_SESSION['saml_requests']=array_slice($pending,-5,null,true);
        if($samlRequest['force']) {
            forgetRememberedLogin($db); unset($_SESSION['user_id'],$_SESSION['expires'],$_SESSION['credential']); $user=null;
        }
        if($samlRequest['passive'] && !$user) {unset($_SESSION['saml_requests'][$handle]);throw new DomainException('Eine interaktive Anmeldung ist erforderlich.',403);}
        header('Location: '.withQuery('index.php',['saml_login'=>$handle]),true,303); exit;
    }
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
    if (in_array($page, ['system', 'team', 'updates','pairing'], true) && $user && empty($user['admin'])) {
        throw new DomainException('Dieser Bereich ist Administratoren vorbehalten.', 403);
    }
    if ($page === 'updates' && $user) require dirname(__DIR__) . '/src/updater.php';
    if ($user && in_array($page, ['system', 'team'], true)) {
        $managedClients = connectedServices($db, (int) $user['id'], true);
        $linkAccess = $db->query('SELECT service_id,user_id FROM portal_service_users')->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_COLUMN);
        $serviceRoles = ProductionPortal\serviceRoleData($db);
        $clientAccess = $db->query('SELECT client_id, user_id FROM portal_client_users')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
        if($page==='system')$pairingUsers=$db->query('SELECT u.id,u.username,p.first_name,p.last_name FROM users u LEFT JOIN portal_profiles p ON u.id=p.user_id WHERE u.active=1 ORDER BY u.username COLLATE NOCASE')->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($user && $page === 'team') {
        $accessServices=[];
        foreach($managedClients as $client)$accessServices[]=$client+['access_key'=>$client['id'],'access_action'=>'client_access','access_field'=>'client_id','users'=>[]];
        foreach($accessServices as &$entry)$entry['users']=$clientAccess[$entry['id']]??[];unset($entry);
        foreach($services as $link)$accessServices[]=$link+['order_key'=>'link:'.$link['id'],'access_key'=>'link-'.$link['id'],'access_action'=>'link_access','access_field'=>'service_id','users'=>$linkAccess[$link['id']]??[]];
        $accessServices=ProductionPortal\sortServiceItems($db,$accessServices);
        $accounts = $db->query("SELECT users.id, username, admin, active, \"production-cloud\",
            first_name, last_name, avatar_type, COALESCE(e.email, '') AS email FROM users LEFT JOIN portal_profiles ON portal_profiles.user_id = users.id LEFT JOIN portal_account_emails e ON e.user_id = users.id
            WHERE NOT EXISTS (SELECT 1 FROM portal_deleted_accounts d WHERE d.user_id=users.id)
            ORDER BY active DESC, COALESCE(NULLIF(TRIM(first_name || ' ' || last_name), ''), username) COLLATE NOCASE")
            ->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($async && !$user && !in_array($_POST['action'] ?? '', ['login', 'logout', 'mfa_verify','passkey_options','passkey_verify','passkey_login_options','passkey_login_verify','mfa_cancel'], true)) {
        asyncReply(401, ['message'=>'Deine Sitzung ist abgelaufen. Bitte melde dich erneut an. Deine Eingaben bleiben bis dahin in dieser Seite erhalten.']);
    }
    if ($page !== 'updates' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && ($user || in_array($_POST['action'] ?? '', ['login', 'logout', 'mfa_verify','passkey_options','passkey_verify','passkey_login_options','passkey_login_verify','mfa_cancel'], true))) {
        $csrf = $_POST['csrf'] ?? null;
        if (!validToken($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            throw new DomainException('Bitte lade das Portal neu und versuche es erneut.', 403);
        }
        $action = $_POST['action'] ?? '';
        $destination = 'index.php';
        if(in_array($action,['client_save','client_access','account'],true)
            && (isset($_POST['role_catalog_present'])||isset($_POST['role_assignments_present'])||isset($_POST['tool_roles_present'])||isset($_POST['saml_encryption_present']))
            && ($_POST['role_form_complete']??'')!=='1')throw new InvalidArgumentException('Das Formular wurde nicht vollständig übertragen. Es wurde nichts gespeichert. Bitte die PHP-Eingabegrenzen prüfen.');
        if ($action === 'logout') {
            $flow=$user&&isset($_SESSION['portal_session'])?ProductionPortal\beginSamlLogout($db,(int)$user['id'],$_SESSION['portal_session']):null;
            if($user && isset($_SESSION['portal_session']))ProductionPortal\revokePortalSessions($db,(int)$user['id'],$_SESSION['portal_session']);
            forgetRememberedLogin($db);
            $_SESSION = ['signed_out'=>true,'csrf'=>token()];
            if($flow&&($flow['queue']||$flow['results']))$_SESSION['saml_logout']=$flow;
            $destination=isset($_SESSION['saml_logout'])?withQuery(httpsUrl($config['portal_url']),['saml'=>'logout']):'index.php?page=logout';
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
            unset($_SESSION['passkey_login']);
            $name = $_POST['username'] ?? null;
            $password = $_POST['password'] ?? null;
            $account = ProductionPortal\loginAccount($db, $name);
            $hash = $account['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
            if (!is_string($password) || strlen($password) > 72 || str_contains($password, chr(0))
                || !password_verify($password, $hash) || !$account) {
                throw new DomainException('Benutzername, E-Mail-Adresse oder Passwort ist ungültig.', 401);
            }
            $destination = loginReturnTarget($_POST['return_to'] ?? null);
            if(ProductionPortal\mfaEnabled($db,(int)$account['id'])){
                session_regenerate_id(true);
                unset($_SESSION['user_id'],$_SESSION['expires'],$_SESSION['credential'],$_SESSION['portal_session']);
                $_SESSION['mfa_pending']=['id'=>(int)$account['id'],'credential'=>hash('sha256',$account['password']),'expires'=>time()+300,'remember'=>($_POST['remember']??'')==='1','return_to'=>$destination];
                $_SESSION['csrf']=token();$destination='index.php?mfa=1';
            }else ProductionPortal\finishPortalLogin($db,$account,($_POST['remember']??'')==='1');
        } elseif(in_array($action,['passkey_login_options','passkey_login_verify'],true)){
            require dirname(__DIR__).'/src/passkey-login-actions.php';
        } elseif (str_starts_with((string)$action,'mfa_') || str_starts_with((string)$action,'passkey_')) {
            try { require dirname(__DIR__).'/src/mfa-actions.php'; }
            catch(ReportUri\Passkeys\WebAuthnException $exception){throw new DomainException('Der Passkey konnte nicht bestätigt werden. Bitte versuche es erneut.',403);}
        } elseif ($action === 'session_revoke' && $user) {
            $others=($_POST['others']??'')==='1';
            $id=$others?($_SESSION['portal_session']??''):($_POST['session_id']??'');
            ProductionPortal\revokePortalSessions($db,(int)$user['id'],is_string($id)?$id:'',$others);
            $_SESSION['notice']='Sitzung abgemeldet.';
            $destination='index.php';
            if($id===($_SESSION['portal_session']??'') && ($_POST['others']??'')!=='1'){
                forgetRememberedLogin($db);$_SESSION=['signed_out'=>true];session_regenerate_id(true);$destination='index.php?page=logout';
            }
        } elseif ($action === 'saml_consent' && $user) {
            $handle=$_POST['saml_handle']??null;
            $pending=validToken($handle)?($_SESSION['saml_requests'][$handle]??null):null;
            if(!is_array($pending))throw new DomainException('Die SAML-Anmeldung ist ungültig oder wurde bereits abgeschlossen.',400);
            ProductionPortal\samlContinue($db,httpsUrl($config['portal_url']),$handle,$pending,(int)$user['id'],$design,$hasLogo,$_POST);
        } elseif ($action === 'profile' && $user) {
            $email = emailAddress($_POST['email'] ?? '', true);
            if ($email !== $user['email']) {
                $current = $_POST['email_password'] ?? null;
                if (!is_string($current) || strlen($current) > 72 || str_contains($current, chr(0)) || !password_verify($current, $user['password'])) {
                    throw new InvalidArgumentException('Zum Ändern der E-Mail-Adresse ist dein aktuelles Passwort erforderlich.');
                }
            }
            $db->beginTransaction();
            saveAccountEmail($db, (int) $user['id'], $email);
            saveProfile($db, (int) $user['id'], $_POST, $_FILES['avatar'] ?? []);
            $db->commit();
            $_SESSION['notice'] = 'Profil gespeichert.';
            $destination .= '?page=profile';
        } elseif ($action === 'remove_avatar' && $user) {
            $db->prepare('UPDATE portal_profiles SET avatar = NULL, avatar_type = NULL WHERE user_id = ?')
                ->execute([$user['id']]);
            $_SESSION['notice'] = 'Profilbild entfernt.';
            $destination .= '?page=profile';
        } elseif ($action === 'password' && $user) {
            $hash = changeProfilePassword($db, $user, $_POST);
            unset($_SESSION['totp_setup'],$_SESSION['passkey_challenge']);
            $db->prepare('DELETE FROM portal_remembered_logins WHERE user_id = ?')->execute([$user['id']]);
            forgetRememberedLogin($db);
            session_regenerate_id(true);
            $_SESSION['credential'] = hash('sha256', $hash);
            $db->prepare('UPDATE portal_sessions SET credential=? WHERE id=?')->execute([$_SESSION['credential'],$_SESSION['portal_session']]);
            $_SESSION['csrf'] = token();
            $_SESSION['notice'] = 'Passwort geändert.';
            $destination .= '?page=profile';
        } elseif($action==='pair_approve'&&!empty($user['admin'])){
            $handle=$_POST['handle']??null;$pending=validToken($handle)?($_SESSION['service_pairings'][$handle]??null):null;
            if(!$pending)throw new DomainException('Bitte die Einrichtung im Tool neu starten.',400);
            $next=ProductionPortal\approveServicePairing($db,$pending,is_array($_POST['initial_users']??null)?$_POST['initial_users']:[]);
            unset($_SESSION['service_pairings'][$handle]);$_SESSION['pairing_next']=$next;
            $destination='index.php?page=pairing';
        } elseif($action==='tool_discover'&&!empty($user['admin'])){
            $url=PortalSuitePairing\Http::url($_POST['tool_url']??null);
            if(parse_url($url,PHP_URL_QUERY)!==null)throw new InvalidArgumentException('Bitte die Startadresse ohne Parameter verwenden.');
            $base=rtrim($url,'/');$info=PortalSuitePairing\Http::json($base.'/portal-setup.php');
            if(($info['version']??null)!==1)throw new InvalidArgumentException('Das Tool unterstützt diese Version der Einrichtung nicht.');
            $app=$info['application']??null;
            $setup=ProductionPortal\pairingToolPath($app,$info['setup_path']??null);
            $target=PortalSuitePairing\Http::query($base.'/'.$setup,['portal_setup_issuer'=>httpsUrl($config['portal_url'])]);
            if($async)asyncReply(200,['message'=>'Kompatibles Tool erkannt. Melde dich dort als Administrator an und setze die Einrichtung fort.','setup_url'=>$target,'csrf'=>$_SESSION['csrf']]);
            $_SESSION['tool_setup_url']=$target;$destination='index.php?page=system#connected-services';
        } elseif($action==='metadata_import'&&!empty($user['admin'])){
            $xml=$_POST['metadata_xml']??'';if(!is_string($xml))throw new InvalidArgumentException('Ungültige Metadaten.');
            if(trim($xml)==='')$xml=PortalSuitePairing\Http::request(PortalSuitePairing\Http::url($_POST['metadata_url']??null));
            $metadata=ProductionPortal\parseServiceMetadata($xml);
            if($async)asyncReply(200,['message'=>'Metadaten geladen. Bitte Dienst und Rücksprungadresse prüfen und danach speichern.','metadata'=>$metadata,'csrf'=>$_SESSION['csrf']]);
            throw new InvalidArgumentException('Bitte die Metadaten-Vorschau mit aktiviertem JavaScript verwenden oder Entity-ID und ACS-Adresse manuell eintragen.');
        } elseif($action==='saml_encryption_test'&&!empty($user['admin'])){
            $result=ProductionPortal\testSamlEncryption($db,$_POST['client_id']??null);
            $message='Portal-Verschlüsselungstest erfolgreich. WordPress-Entschlüsselung bitte separat testen.';
            if($async)asyncReply(200,['message'=>$message,'encryption_test'=>$result,'csrf'=>$_SESSION['csrf']]);
            $_SESSION['notice']=$message;$destination='index.php?page=system#connected-services';
        } elseif ($action==='saml_rotate'  && !empty($user['admin'])) {
            if(($_POST['confirm_saml_rotate']??'')!=='1')throw new DomainException('Bitte den Zertifikatswechsel bestätigen.',400);
            ProductionPortal\samlRotate($db);
            $_SESSION['notice']='SAML-Zertifikat ersetzt. Externe Dienste müssen die neuen IdP-Metadaten übernehmen.';
            $destination='index.php?page=system#connected-services';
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
        } elseif ($action === 'service_order' && !empty($user['admin'])) {
            ProductionPortal\saveServiceOrder($db, $_POST['order'] ?? null, $apps, $config);
            $_SESSION['notice'] = 'Dienstreihenfolge gespeichert.';
            $destination .= '?page=system#service-order';
        } elseif (in_array($action, ['service', 'service_delete'], true) && !empty($user['admin'])) {
            saveService($db, $_POST, $action === 'service_delete');
            $_SESSION['notice'] = $action === 'service_delete' ? 'Dienst entfernt.' : 'Dienst gespeichert.';
            $destination .= '?page=system#services';
        } elseif ($action === 'link_access' && !empty($user['admin'])) {
            ProductionPortal\saveLinkServiceAccess($db,$_POST);
            ProductionPortal\queueConnectedNotification($db);
            $_SESSION['notice']='Kontofreigaben gespeichert.';
            $destination .= '?page=team#service-access';
        } elseif ($action === 'client_access' && !empty($user['admin'])) {
            saveConnectedServiceAccess($db, $_POST);
            $_SESSION['notice'] = 'Kontofreigaben gespeichert.';
            $destination .= '?page=team#service-access';
        } elseif ($action === 'mail_settings' && !empty($user['admin'])) {
            saveMailSettings($db, $_POST);
            $_SESSION['notice'] = 'E-Mail-Einstellungen gespeichert.';
            $destination .= '?page=system#email';
        } elseif ($action === 'mail_test' && !empty($user['admin'])) {
            if (!allowEmailRequest($db, 'test:' . $user['id'], 5)) throw new InvalidArgumentException('Bitte später erneut versuchen.');
            $testSettings = ProductionPortal\validatedMailSettings($db, $_POST);
            try {
                sendPortalEmail($db, emailAddress($user['email']), 'Testnachricht des Produktionsportals', 'Der E-Mail-Versand des Produktionsportals funktioniert.', $testSettings);
            } catch (Throwable $e) { throw new InvalidArgumentException('Testmail fehlgeschlagen. Prüfe SMTP-Einstellungen und deine Profil-E-Mail-Adresse.'); }
            $_SESSION['notice'] = 'Testmail an deine Profil-E-Mail-Adresse versendet.';
            $destination .= '?page=system#email';
        } elseif ($action === 'invite_resend' && !empty($user['admin'])) {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $target = $id ? portalUser($db, $id) : null;
            if (!$target) throw new InvalidArgumentException('Bitte ein aktives Teamkonto wählen.');
            if (!allowEmailRequest($db, 'invite:' . $id, 3)) throw new InvalidArgumentException('Für dieses Konto wurden bereits mehrere E-Mails gesendet. Bitte später erneut versuchen.');
            try { deliverPasswordLink($db, $config, $id, 'reset'); }
            catch (RuntimeException $e) { throw new InvalidArgumentException($e->getMessage()); }
            $_SESSION['notice'] = 'Link zum Passwortzurücksetzen versendet.';
            $destination .= '?page=team';
        } elseif ($action === 'account_delete' && !empty($user['admin'])) {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$id || ($_POST['confirm_delete'] ?? '') !== '1') throw new InvalidArgumentException('Bitte das Löschen des Kontos bestätigen.');
            ProductionPortal\deleteTeamAccount($db, $id, (int) $user['id']);
            $_SESSION['notice'] = 'Konto und zugehörige Portaldaten gelöscht.';
            $destination .= '?page=team';
        } elseif ($action === 'account_role' && !empty($user['admin'])) {
            $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $role=$_POST['role']??null;if(!$id||!in_array($role,['admin','user'],true))throw new InvalidArgumentException('Ungültiges Konto oder Rolle.');
            $active=isset($_POST['active']);
            $db->beginTransaction();
            ProductionPortal\saveAccountRole($db,$id,$role==='admin',$active,(int)$user['id']);
            if(!$active)foreach(['portal_remembered_logins','portal_sessions','portal_password_links'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=?')->execute([$id]);
            $db->commit();
            $_SESSION['notice']='Rolle und Kontostatus gespeichert.';$destination.='?page=team';
        } elseif ($action === 'account' && !empty($user['admin'])) {
            $destination .= '?page=team';
            $name = username(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
            $email = emailAddress($_POST['email'] ?? '', isset($_POST['id']));
            if (!isset($_POST['id']) && trim(ProductionPortal\settingsText($_POST, 'first_name', 120) . ' ' . ProductionPortal\settingsText($_POST, 'last_name', 120)) === '') throw new InvalidArgumentException('Bitte den Namen des neuen Kontos eingeben.');
            if (!isset($_POST['id']) && mailSettings($db)['host'] === '') throw new InvalidArgumentException('Bitte zuerst unter System → E-Mail den SMTP-Versand einrichten.');
            $active = isset($_POST['active']) ? 1 : 0;
            $cloud = in_array('production-cloud', $disabledSso, true) ? null : (int) isset($_POST['production-cloud']);
            $db->beginTransaction();
            if (isset($_POST['id'])) {
                $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new DomainException('Ungültiges Konto.', 400);
                }
                $stmt = $db->prepare('UPDATE users SET "production-cloud" = COALESCE(?, "production-cloud") WHERE id = ? AND username = ?');
                $stmt->execute([$cloud, $id, $name]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('Dieses Konto kann hier nicht bearbeitet werden.', 403);
                }
            } else {
                $hash = passwordHash(token());
                $stmt = $db->prepare('INSERT INTO users (username, password, active, "production-cloud")
                    VALUES (?, ?, ?, ?) ON CONFLICT(username) DO NOTHING');
                $stmt->execute([$name, $hash, $active, $cloud ?? 0]);
                if ($stmt->rowCount() === 0) {
                    throw new InvalidArgumentException('Der Benutzername ist bereits vergeben.');
                }
            }
            if (isset($_POST['id']) && !$active) {
                $db->prepare('DELETE FROM portal_remembered_logins WHERE user_id = ?')->execute([$id]);
                $db->prepare('DELETE FROM portal_sessions WHERE user_id = ?')->execute([$id]);
                $db->prepare('DELETE FROM portal_password_links WHERE user_id = ?')->execute([$id]);
            }
            $profileId = isset($_POST['id']) ? $id : (int) $db->lastInsertId();
            $role = isset($_POST['role_present']) ? isset($_POST['admin']) : (bool) ($db->query('SELECT admin FROM users WHERE id=' . $profileId)->fetchColumn());
            ProductionPortal\saveAccountRole($db, $profileId, $role, (bool) $active, (int) $user['id']);
            if (isset($_POST['tools_present'])) ProductionPortal\saveAccountTools($db, $profileId, $_POST['tools'] ?? []);
            ProductionPortal\saveAccountServiceRoles($db,$profileId,$_POST);
            if (isset($_POST['link_tools_present'])) ProductionPortal\saveAccountLinkServices($db,$profileId,$_POST['links']??[]);
            if($profileId===(int)$user['id']&&$email!==$user['email'])throw new InvalidArgumentException('Deine eigene E-Mail-Adresse bitte im Profil mit Passwortbestätigung ändern.');
            saveAccountEmail($db, $profileId, $email);
            saveProfile($db, $profileId, array_intersect_key($_POST, ['first_name' => true, 'last_name' => true]));
            $db->commit();
            $_SESSION['notice'] = 'Konto gespeichert.';
            if (!isset($_POST['id']) && $active) {
                try { deliverPasswordLink($db, $config, $profileId, 'invite'); $_SESSION['notice'] = 'Konto angelegt und Einladung per E-Mail versendet.'; }
                catch (RuntimeException $e) { $_SESSION['notice_warning'] = true; $_SESSION['notice'] = 'Konto angelegt. Der E-Mail-Versand ist fehlgeschlagen. Bitte SMTP prüfen und die Einladung unter Team erneut senden.'; }
            }
        } else {
            throw new DomainException('Für diese Aktion fehlt die Freigabe.', 403);
        }
        if(in_array($action,['profile','remove_avatar','account','account_role','design','service_order','service','service_delete','client_save'],true))ProductionPortal\queueConnectedNotification($db);
        if ($async) {
            $message = $_SESSION['notice'] ?? 'Gespeichert.';
            $warning = !empty($_SESSION['notice_warning']);
            unset($_SESSION['notice'], $_SESSION['notice_warning']);
            asyncReply(200, ['message'=>$message,'warning'=>$warning,'destination'=>$destination,'csrf'=>$_SESSION['csrf'] ?? '', 'navigate'=>in_array($action, ['login','logout','pair_approve','mfa_verify','passkey_verify','passkey_login_verify','mfa_cancel'], true)||($action==='session_revoke'&&$destination==='index.php?page=logout')]);
        }
        header('Location: ' . $destination, true, 303);
        exit;
    }

    $samlHandle=$_GET['saml_login']??null;
    $samlRequest=validToken($samlHandle)?($_SESSION['saml_requests'][$samlHandle]??null):null;
    if(isset($_GET['saml_login']) && !$samlRequest)throw new DomainException('Die SAML-Anmeldung ist ungültig oder wurde bereits abgeschlossen.',400);
    if($samlRequest && ($samlRequest['expires']??0)<=time()){unset($_SESSION['saml_requests'][$samlHandle]);throw new ProductionPortal\SamlLoginExpired('Die SAML-Anmeldung ist abgelaufen. Bitte im Dienst erneut starten.',400);}
    if($user && $samlRequest){
        ProductionPortal\samlContinue($db,httpsUrl($config['portal_url']),$samlHandle,$samlRequest,(int)$user['id'],$design,$hasLogo);
    }
    $request = $_SESSION['request'] ?? null;
    if ($request && $request[3] <= time()) {
        unset($_SESSION['request']);
        $request = null;
    }
    if ($user && $request && $page!=='logout') {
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
        $visibleLinkServices = ProductionPortal\linkServicesForUser($db,(int)$user['id']);
        if ($page === 'home' && !empty($user['admin'])) {
            $assignedIds = array_column($connectedCards, 'id');
            $unassignedClients = array_filter(
                connectedServices($db, (int) $user['id'], true),
                static fn (array $client): bool => !in_array($client['id'], $assignedIds, true)
            );
            $visibleIds=array_column($visibleLinkServices,'id');
            foreach($services as $link)if(!in_array($link['id'],$visibleIds,true))$unassignedClients[]=['id'=>'link-'.$link['id'],'name'=>$link['name']];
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
    http_response_code($exception->getCode() ?: 400);
    $error = $exception->getMessage();
    $serviceFailureExpired = $exception instanceof ProductionPortal\SamlLoginExpired;
} catch (Throwable $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    $error = 'Das Portal ist derzeit nicht verfügbar.';
    error_log('Production Portal: ' . get_class($exception));
}
if ($async && $error !== null) asyncReply(http_response_code() ?: 500, ['message'=>$error]);
if(!$user && isset($_SESSION['mfa_pending'])){
    $pending=$_SESSION['mfa_pending'];
    if(($pending['expires']??0)<=time()){unset($_SESSION['mfa_pending']);$error='Die zusätzliche Prüfung ist abgelaufen. Bitte melde dich erneut an.';}
    else{require dirname(__DIR__).'/src/mfa-login-view.php';exit;}
}
if ($page==='logout' || (!$user && !empty($_SESSION['signed_out'])) || ($_POST['action'] ?? '')==='logout') {
    require_once dirname(__DIR__).'/src/saml-view.php';
    if($error!==null)ProductionPortal\samlFailure($error,http_response_code() ?: 500,$design,$hasLogo);
    header('Content-Type: text/html; charset=utf-8');
    echo ProductionPortal\portalLogoutPage($user!==null,$styleNonce,$design,$hasLogo,$_SESSION['csrf'],['results'=>$_SESSION['logout_results']??[]]);
    exit;
}

if ($error !== null && ($_POST['action'] ?? '') !== 'login'
    && (in_array($_GET['saml'] ?? '', ['sso','slo','logout'], true) || isset($_GET['saml_login']) || isset($_GET['launch']) || ($_POST['action'] ?? '') === 'saml_consent')) {
    require_once dirname(__DIR__).'/src/saml-view.php';
    ProductionPortal\samlFailure($error,http_response_code() ?: 500,$design,$hasLogo,$serviceFailureExpired);
}

$showUpdates = $page === 'updates' && !empty($user['admin']);
$showSystem = $page === 'system' && !empty($user['admin']);
$showTeam = $page === 'team' && !empty($user['admin']);
$showProfile = $page === 'profile' && $user;
$notice = $_SESSION['notice'] ?? null;
$noticeWarning = !empty($_SESSION['notice_warning']);
unset($_SESSION['notice'], $_SESSION['notice_warning']);
if (!$user) {
    require_once dirname(__DIR__).'/src/saml-view.php';
    header('Content-Type: text/html; charset=utf-8');
    echo ProductionPortal\portalLoginPage($styleNonce,$design,$hasLogo,[
        'csrf'=>$_SESSION['csrf'],
        'return_to'=>loginReturnTarget($_POST['return_to'] ?? ('index.php'.(!empty($_SERVER['QUERY_STRING'])?'?'.$_SERVER['QUERY_STRING']:''))),
        'username'=>is_string($_POST['username']??null) && strlen($_POST['username'])<=254?$_POST['username']:'',
        'remember'=>($_POST['remember']??'')==='1',
        'error'=>$error,'notice'=>$notice,'warning'=>$noticeWarning
    ]);
    exit;
}
$cards = [];
if ($user) {
    foreach ($links as $key => $link) {
        [$name, $description] = $apps[$key];
        $cards[] = ['name' => $ssoServices[$key]['name'] ?? $name,
            'order_key' => 'sso:' . $key, 'description' => $ssoServices[$key]['description'] ?? $description, 'url' => $link, 'icon' => $serviceIcons[$key] ?? $key];
    }
    foreach ($connectedCards as $service) {
        $cards[] = array_replace($service, ['icon' => $service['icon'] ?: 'website']);
    }
    foreach ($visibleLinkServices as $service) {
        $cards[] = $service + ['order_key' => 'link:' . $service['id'], 'icon' => $serviceIcons[$service['id']] ?? 'website'];
    }
    $cards = ProductionPortal\sortServiceItems($db, $cards);
}
// Resolve only freshly authorized cards; never accept an external URL from the request.
if ($user && isset($_GET['launch']) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && $error === null) {
    $launchCard = null;
    foreach ($cards as $card) {
        if (is_string($_GET['launch']) && $card['order_key'] === $_GET['launch']) {
            $launchCard = $card;
            break;
        }
    }
    if ($launchCard === null) {
        http_response_code(403);
        $error = 'Dieser Dienst ist für dein Konto nicht verfügbar.';
        require_once dirname(__DIR__).'/src/saml-view.php';
        ProductionPortal\samlFailure($error,403,$design,$hasLogo);
    } else {
        require_once dirname(__DIR__).'/src/saml-view.php';
        header("Content-Security-Policy: default-src 'none'; script-src 'self' 'nonce-$styleNonce'; style-src 'self' 'nonce-$styleNonce'; img-src 'self' data:; font-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo ProductionPortal\serviceLaunchPage($launchCard['url'],$styleNonce,$design,$hasLogo,$launchCard['name']);
        exit;
    }
}
$title = ($design['company_name'] !== '' ? $design['company_name'] . ' · ' : '') . 'Produktionsportal';
$documentTitle = match (true) { $showUpdates => 'Updates · ', $showSystem => 'System · ', $showTeam => 'Team · ', $showProfile => 'Mein Profil · ', default => '' } . 'Produktionsportal' . ($design['company_name'] !== '' ? ' · ' . $design['company_name'] : '');
?>
<!doctype html>
<html lang="de" data-default-theme="<?= e($design['theme']) ?>" data-bs-theme="<?= $design['theme'] === 'dark' ? 'dark' : 'light' ?>">
<head><link rel="stylesheet" href="suite-ui.css?v=<?= (int) filemtime(__DIR__ . '/suite-ui.css') ?>"><script src="suite-ui.js?v=<?= (int) filemtime(__DIR__ . '/suite-ui.js') ?>" defer></script><link rel="stylesheet" href="password-visibility.css?v=2"><script src="password-visibility.js?v=2" defer></script>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($documentTitle) ?></title><link rel="icon" type="image/png" sizes="32x32" href="assets/portal-tab.png?v=2">
<script src="toast.js?v=<?= (int) filemtime(__DIR__ . '/toast.js') ?>" defer></script>
<script src="async-forms.js?v=<?= (int) filemtime(__DIR__ . '/async-forms.js') ?>" defer></script>
<script src="theme.js?v=<?= (int) filemtime(__DIR__ . '/theme.js') ?>"></script>
<?php if($showProfile): ?><script src="security-profile.js?v=<?= (int)filemtime(__DIR__.'/security-profile.js') ?>" defer></script><script src="assets/qr/qrcode.js?v=<?= (int)filemtime(__DIR__.'/assets/qr/qrcode.js') ?>" defer></script><script src="totp-qr.js?v=<?= (int)filemtime(__DIR__.'/totp-qr.js') ?>" defer></script><?php endif ?>
<?php if ($showProfile || $showTeam || $showSystem): ?><script src="account-ui.js?v=<?= (int) filemtime(__DIR__ . '/account-ui.js') ?>" defer></script><?php endif ?>
<?php if ($user): ?><script src="service-order.js?v=<?= (int) filemtime(__DIR__ . '/service-order.js') ?>" defer></script><script src="navigation.js?v=<?= (int) filemtime(__DIR__ . '/navigation.js') ?>" defer></script><script src="services-menu.js?v=<?= (int) filemtime(__DIR__ . '/services-menu.js') ?>" defer></script><?php endif ?>
<link rel="stylesheet" href="assets/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="assets/bootstrap-icons/bootstrap-icons.css">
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
<script src="service-roles.js?v=<?= (int) filemtime(__DIR__.'/service-roles.js') ?>" defer></script>
<script src="pairing.js?v=<?= (int) filemtime(__DIR__.'/pairing.js') ?>" defer></script>
</head>
<body>
<nav class="navbar navbar-expand-xl navbar-dark sticky-top shadow-sm portal-navbar" aria-label="Hauptnavigation">
    <div class="container portal-header-container">
        <a class="navbar-brand suite-brand d-flex align-items-center gap-2 me-0" href="index.php">
<?php require_once dirname(__DIR__).'/src/portal-updater/brand.php'; PortalSuiteUi\brand($design['company_name'],$hasLogo?'brand-logo.php':'','Produktionsportal','assets/portal.svg'); ?>
        </a>
        <?php if ($user): ?>
            <button class="navbar-toggler" type="button" data-portal-navigation-toggle aria-controls="portal-navigation" aria-expanded="false" aria-label="Navigation öffnen"><i class="bi bi-list" aria-hidden="true"></i></button>
            <div class="collapse navbar-collapse" id="portal-navigation">
            <div class="navbar-nav ms-xl-3 me-auto">
                <a class="nav-link <?= $page === 'home' ? 'active' : '' ?>" href="index.php" <?= $page === 'home' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-house service-icon" aria-hidden="true"></i>
                    <span>Übersicht</span>
                </a>
                <?php if (!empty($user['admin'])): ?>
                    <a class="nav-link <?= $showTeam ? 'active' : '' ?>" href="?page=team" <?= $showTeam ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-person-gear service-icon" aria-hidden="true"></i>
                        <span>Team</span>
                    </a>
                <?php endif ?>
            </div>
            <div class="navbar-nav ms-xl-auto align-items-xl-center gap-xl-2 portal-nav-tools">
                <?php if (!empty($user['admin'])): ?>
                    <a class="nav-link px-2 <?= $showSystem ? 'active' : '' ?>" href="?page=system" <?= $showSystem ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-gear service-icon" aria-hidden="true"></i>
                        <span>System</span>
                    </a>
                <?php endif ?>
                <?php if ($cards): ?>
                    <details class="nav-item dropdown services-menu" data-header-dropdown>
                        <summary class="nav-link dropdown-toggle px-2">
                            <i class="bi bi-grid-3x3-gap-fill service-icon" aria-hidden="true"></i>
                            <span>Dienste</span>
                        </summary>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm mt-1" aria-label="Dienste">
                            <?php foreach ($cards as $card): ?>
                                <li>
                                    <a class="dropdown-item d-flex align-items-start gap-2" href="<?= e(withQuery('index.php', ['launch'=>$card['order_key']])) ?>" target="_blank" rel="noopener noreferrer">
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
                        <i class="bi bi-box-arrow-right service-icon" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
            </div>
        <?php endif ?>
    </div>
</nav>
<main class="container <?= $user && $page === 'home' ? 'portal-overview' : 'portal-container' ?> py-4">
    <?php if ($error): ?><div data-initial-toast data-type="danger" role="alert" class="alert alert-danger"><?= e($error) ?></div><?php endif ?>
    <?php if ($notice): ?><div data-initial-toast data-type="<?= $noticeWarning ? 'warning' : 'success' ?>" role="status" class="alert <?= $noticeWarning ? 'alert-warning' : 'alert-success' ?>"><?= e($notice) ?></div><?php endif ?>
    <?php if ($page==='pairing'&&!empty($user['admin'])): ?>
        <?php require dirname(__DIR__).'/src/pairing-view.php'; ?>
    <?php elseif ($showUpdates): ?>
        <?php PortalSuiteUpdater\render($updateState); ?>
        <script src="updater-ui.js?v=<?= (int) filemtime(__DIR__ . '/updater-ui.js') ?>" defer></script>
    <?php elseif ($showSystem): ?>
        <?php require dirname(__DIR__) . '/src/system-view.php'; ?>
    <?php elseif ($showTeam): ?>
        <?php require dirname(__DIR__) . '/src/team-view.php'; ?>
    <?php elseif ($showProfile): ?>
        <?php require dirname(__DIR__) . '/src/profile-view.php'; ?>
    <?php else: ?>
        <?php require dirname(__DIR__).'/src/dashboard-profile.php'; ?>
        <h1 class="h4">Deine Anwendungen</h1>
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
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 row-cols-xxl-5 mb-3 g-3">
            <?php foreach ($cards as $card): ?>
                <div class="col">
                    <a class="card portal-service h-100" href="<?= e(withQuery('index.php', ['launch'=>$card['order_key']])) ?>" target="_blank" rel="noopener noreferrer">
                        <div class="card-body">
                            <h2 class="card-title h5 text-break" dir="auto">
                                <?php serviceIcon($card['icon']); ?>
                                <span class="portal-service-title"><?= e($card['name']) ?></span>
                                <i class="bi bi-box-arrow-up-right service-icon" aria-hidden="true"></i>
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
        <?php require dirname(__DIR__).'/src/sessions-view.php'; ?>
    <?php endif ?>
</main>
<?php require dirname(__DIR__) . '/src/footer.php'; ?>
</body>
</html>
