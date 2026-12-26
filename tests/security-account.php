<?php
declare(strict_types=1);
require __DIR__.'/../src/local.php';
require __DIR__.'/../src/auth.php';
require __DIR__.'/../src/sessions.php';
require __DIR__.'/../src/mfa.php';
use function ProductionPortal\{initializeRememberedLogins,initializeSessions,initializeMfa,registerPortalSession,validPortalSession,revokePortalSessions,rememberLogin,restorePortalSession,totp,verifyMfaCode,newRecoveryCodes};
ob_start();
session_start();
function expect(bool $value,string $message): void {if(!$value)throw new RuntimeException($message);}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,active INTEGER,password TEXT)');
$db->exec("INSERT INTO users VALUES(1,1,'test-hash'),(2,1,'other-hash')");
initializeRememberedLogins($db);initializeSessions($db);initializeMfa($db);
$account=['id'=>1,'password'=>'test-hash'];$_SESSION=['expires'=>time()+1800];
registerPortalSession($db,$account);$first=$_SESSION['portal_session'];
rememberLogin($db,$account);$remember=$_SESSION['remember_hash'];
registerPortalSession($db,$account,$remember);$second=$_SESSION['portal_session'];
expect(validPortalSession($db,$account),'Current session must validate');
revokePortalSessions($db,2,$second);
expect(validPortalSession($db,$account),'Another account cannot revoke session');
revokePortalSessions($db,1,$first);
expect(validPortalSession($db,$account),'Revoking one device preserves another');
expect((int)$db->query('SELECT COUNT(*) FROM portal_remembered_logins')->fetchColumn()===1,'Other remember token remains');
revokePortalSessions($db,1,$second);
expect(!validPortalSession($db,$account),'Revoked session must not migrate or authenticate');
expect((int)$db->query('SELECT COUNT(*) FROM portal_remembered_logins')->fetchColumn()===0,'Associated remember login revoked');
$_SESSION=['expires'=>time()+1800];registerPortalSession($db,$account);$current=$_SESSION['portal_session'];
registerPortalSession($db,$account);$other=$_SESSION['portal_session'];$_SESSION['portal_session']=$current;
revokePortalSessions($db,1,$current,true);
expect(validPortalSession($db,$account),'Revoke others retains current');
expect((int)$db->query('SELECT COUNT(*) FROM portal_sessions')->fetchColumn()===1,'Other sessions removed');
$secret='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
$uri=ProductionPortal\totpEnrollmentUri($secret,'Firma & Büro','example.user');
parse_str(parse_url($uri,PHP_URL_QUERY),$provisioning);
expect(parse_url($uri,PHP_URL_SCHEME)==='otpauth'&&parse_url($uri,PHP_URL_HOST)==='totp','Authenticator provisioning scheme');
expect($provisioning===['secret'=>$secret,'issuer'=>'Firma & Büro','algorithm'=>'SHA1','digits'=>'6','period'=>'30'],'Provisioning parameters match the existing TOTP implementation');
expect(rawurldecode(ltrim(parse_url($uri,PHP_URL_PATH),'/'))==='Firma & Büro:example.user','Issuer and account label survive URI encoding');
$longUri=ProductionPortal\totpEnrollmentUri($secret,str_repeat('Firma 🔑',120),'example.user');
expect(strlen($longUri)<1200,'Long branding remains scannable');
try{ProductionPortal\totpEnrollmentUri('invalid','Portal','example.user');throw new RuntimeException('Invalid secret accepted');}catch(InvalidArgumentException){}
expect(totp($secret,1)==='287082','RFC 6238 test vector at 59 seconds');
$db->prepare('INSERT INTO portal_mfa VALUES(?,?,-1)')->execute([1,$secret]);
$code=totp($secret,intdiv(time(),30));
expect(verifyMfaCode($db,1,$code),'Current TOTP accepted');
expect(!verifyMfaCode($db,1,$code),'TOTP replay rejected');
expect(!verifyMfaCode($db,1,'123'),'Malformed code rejected');
$codes=newRecoveryCodes($db,1);
expect(count($codes)===10,'Ten recovery codes');
expect(verifyMfaCode($db,1,$codes[0]),'Recovery code accepted');
expect(!verifyMfaCode($db,1,$codes[0]),'Recovery code one-time');
$next=newRecoveryCodes($db,1);
expect(!verifyMfaCode($db,1,$codes[1]),'Rotated code rejected');
expect(verifyMfaCode($db,1,$next[0]),'Replacement code works');
unset($_SESSION['portal_session'],$_SESSION['mfa_verified']);
expect(!validPortalSession($db,$account),'Legacy session cannot bypass newly enabled MFA');
try {ProductionPortal\passkeyOrigin('{"origin":"https://other.example.test"}','https://portal.example.test/index.php');throw new RuntimeException('Wrong origin accepted');}catch(DomainException $expected){}
ProductionPortal\passkeyOrigin('{"origin":"https://portal.example.test","crossOrigin":false}','https://portal.example.test/index.php');
expect(ProductionPortal\passkeyServer('https://portal.example.test/index.php') instanceof ReportUri\Passkeys\WebAuthn,'Bundled WebAuthn autoloader');
$_SESSION['totp_setup']=['secret'=>$secret];$_SESSION['recovery_codes']=['previous-account'];
try {ProductionPortal\finishPortalLogin($db,$account,false);throw new RuntimeException('Second factor requirement bypassed');}catch(DomainException $expected){}
ProductionPortal\finishPortalLogin($db,$account,false,true);
expect(!isset($_SESSION['totp_setup']) && !isset($_SESSION['recovery_codes']),'New authentication clears pending factor setup and one-time displays');
expect(validPortalSession($db,$account),'New authentication registers its current session');
$current=$_SESSION['portal_session'];registerPortalSession($db,$account);$other=$_SESSION['portal_session'];$_SESSION['portal_session']=$current;
$beforeCodes=$db->query('SELECT hash FROM portal_recovery_codes ORDER BY hash')->fetchAll(PDO::FETCH_COLUMN);
$beforeSessions=(int)$db->query('SELECT COUNT(*) FROM portal_sessions')->fetchColumn();
$db->exec('CREATE TABLE grants(user_id INTEGER); INSERT INTO grants VALUES(1); CREATE TRIGGER reject_fixture_delete BEFORE DELETE ON grants BEGIN SELECT RAISE(ABORT,\'fixture rollback\'); END');
try {
    ProductionPortal\configureMfa($db,$account,static function()use($db,$secret){
        $db->exec('DELETE FROM portal_mfa WHERE user_id=1');
        return newRecoveryCodes($db,1);
    });throw new RuntimeException('Failed configuration unexpectedly committed');
}catch(PDOException $expected){}
expect(ProductionPortal\mfaEnabled($db,1),'Failed configuration retains the existing factor');
expect($db->query('SELECT hash FROM portal_recovery_codes ORDER BY hash')->fetchAll(PDO::FETCH_COLUMN)===$beforeCodes,'Failed configuration retains recovery codes');
expect((int)$db->query('SELECT COUNT(*) FROM portal_sessions')->fetchColumn()===$beforeSessions,'Failed configuration rolls back session revocation');
expect(validPortalSession($db,$account),'Failed configuration retains the current session');
$passwordAccount=['password'=>password_hash('fixture-password',PASSWORD_DEFAULT)];
ProductionPortal\requireMfaPassword($passwordAccount,'fixture-password');
try{ProductionPortal\requireMfaPassword($passwordAccount,'incorrect');throw new RuntimeException('Wrong management password accepted');}catch(DomainException){}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);ProductionPortal\initializeMfa($db);
$db->exec("INSERT INTO portal_mfa VALUES(1,'fixture-secret',-1)");$user=$passwordAccount+['id'=>1];$action='mfa_disable';$_POST=['password'=>'incorrect'];
try{require __DIR__.'/../src/mfa-actions.php';throw new RuntimeException('Factor removal accepted an incorrect password');}catch(DomainException $e){expect($e->getCode()===403,'Factor management must validate the current password');}
expect((int)$db->query('SELECT COUNT(*) FROM portal_mfa')->fetchColumn()===1,'Incorrect password changed the factor');
ob_end_clean();echo "PASS account sessions, TOTP, recovery and passkey origin\n";
