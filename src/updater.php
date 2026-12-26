<?php
declare(strict_types=1);
require_once __DIR__.'/portal-updater/controller.php';
require_once __DIR__.'/portal-updater/bootstrap-guard.php';
$rootGuardReady=PortalSuiteUpdater\ensure_private_root_guard(dirname(__DIR__));
$updateState=PortalSuiteUpdater\run([
 'root'=>dirname(__DIR__),'webroot'=>dirname(__DIR__).'/public','state'=>dirname(__DIR__).'/.portal-updater',
 'name'=>'Produktionsportal','repository'=>'Wiwaltill/sso','manifest'=>'portal-version.json',
 'allowed'=>['.htaccess','src/','public/','integrations/','scripts/','config.example.php','portal-version.json','LICENSE','README.md'],
 'protected'=>['config.local.php','portal.sqlite'],
 'required'=>['public/security-profile.js','public/session-watch.js','public/saml-logout.js','src/passkey-login-actions.php','src/service-sessions.php','src/saml-logout.php','src/saml-logout-flow.php','public/assets/qr/qrcode.js','public/assets/qr/LICENSE.txt','public/totp-qr.js','src/AccountUi.php','public/assets/portal.svg','src/sessions.php','src/mfa.php','src/mfa-actions.php','src/mfa-profile-view.php','src/mfa-login-view.php','src/sessions-view.php','src/dashboard-profile.php','src/passkeys/src/WebAuthn.php','src/portal-updater/brand.php','public/passkeys.js','public/service-transfer.js','src/saml-consent.php','src/saml-encryption.php','src/service-role-editor.php','public/service-roles.js','src/service-roles.php','src/service-role-fields.php','src/service-pairing.php','src/pairing-view.php','src/portal-pairing/Http.php','src/portal-pairing/Wizard.php','public/pairing.js','public/portal-pairing.js','src/portal-updater/cleanup.php','src/portal-updater/program-files.php','src/auth-ui.php','src/saml-view.php','src/saml.php','src/saml/openssl.cnf','src/saml/vendor/autoload.php','src/saml/vendor/simplesamlphp/saml2/src/SAML2/Response.php','public/suite-ui.js','public/suite-ui.css','src/portal-updater/bootstrap-guard.php','.htaccess','public/.htaccess','src/service-initial-access.php','public/service-order.js','src/notifications.php','scripts/dispatch_notifications.php','src/portal-updater/footer.php','public/updater-ui.js','public/index.php','src/local.php','src/portal-updater/maintenance.php','src/portal-updater/engine.php','src/portal-updater/controller.php','src/portal-updater/view.php','src/portal-updater/ui.js','portal-version.json'],
 'url'=>'index.php?page=updates',
 'is_admin'=>true,'csrf_name'=>'csrf','csrf'=>$_SESSION['csrf'] ]);
if (!$rootGuardReady) $updateState['error']=trim(($updateState['error'] ?? '').' Die zusätzliche Server-Schutzdatei konnte nicht eingerichtet werden. Bitte Dateirechte prüfen.');
