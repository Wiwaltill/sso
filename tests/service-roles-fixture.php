<?php
declare(strict_types=1);
require __DIR__.'/auth-ui-fixture.php';
foreach(['settings','email','profile','connected-services'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
ProductionPortal\initializeEmail($db);ProductionPortal\initializeProfiles($db);ProductionPortal\initializeConnectedServices($db);
$db->prepare('INSERT INTO users(username,password,active) VALUES (?,?,1)')->execute(['member',password_hash('test-only-password',PASSWORD_DEFAULT)]);
ProductionPortal\saveAccountEmail($db,2,'member@example.org');
$db->exec('INSERT INTO portal_mail_settings VALUES (1,\'{"host":"smtp.example.org"}\')');
ProductionPortal\saveConnectedService($db,['name'=>'Role fixture','description'=>'Test','url'=>'https://service.example.org/','icon'=>'cloud','initial_access_present'=>'1','initial_users'=>['1','2']]);
