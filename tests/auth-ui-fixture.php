<?php
declare(strict_types=1);
// Used only with a disposable root created by the browser test.
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1];
require __DIR__.'/../src/local.php';
ProductionPortal\initializePortal($root,'fixture',password_hash('test-only-password',PASSWORD_DEFAULT));
$db=ProductionPortal\portalDb($root);$db->exec('UPDATE users SET stromplaner=0,"production-cloud"=0');
file_put_contents($root.'/config.local.php','<?php return '.var_export(['portal_url'=>'https://portal.example.org/index.php','apps'=>[]],true).';');
