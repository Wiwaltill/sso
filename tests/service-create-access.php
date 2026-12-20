<?php
declare(strict_types=1);
require __DIR__.'/../src/local.php';require __DIR__.'/../src/settings.php';require __DIR__.'/../src/connected-services.php';
use function ProductionPortal\{portalSettings,initializeConnectedServices,saveService,saveConnectedService,linkServicesForUser,connectedServices};
function create_check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,admin INTEGER,active INTEGER)');$db->exec('INSERT INTO users VALUES (1,1,1),(2,0,1),(3,0,0)');
portalSettings($db);initializeConnectedServices($db);
$fields=['name'=>'Selected link','description'=>'Test','url'=>'https://example.org/','icon'=>'cloud','initial_access_present'=>'1','initial_users'=>['2','2']];
saveService($db,$fields,false);
create_check(count(linkServicesForUser($db,2))===1&&linkServicesForUser($db,1)===[],'Link creation did not assign only chosen accounts');
$client=saveConnectedService($db,$fields+['client_id'=>'']);
create_check(array_column(connectedServices($db,2),'id')===[$client['id']]&&connectedServices($db,1)===[],'SSO creation did not assign only chosen accounts');
foreach([['3'],['999'],['bad'],[['1']],'bad'] as $users){
    $before=[(int)$db->query('SELECT COUNT(*) FROM portal_services')->fetchColumn(),(int)$db->query('SELECT COUNT(*) FROM portal_clients')->fetchColumn()];
    foreach(['link','client'] as $kind){$rejected=false;try{$input=array_replace($fields,['initial_users'=>$users]);$kind==='link'?saveService($db,$input,false):saveConnectedService($db,$input);}catch(InvalidArgumentException $e){$rejected=true;}create_check($rejected,'Invalid initial grants accepted');}
    create_check($before===[(int)$db->query('SELECT COUNT(*) FROM portal_services')->fetchColumn(),(int)$db->query('SELECT COUNT(*) FROM portal_clients')->fetchColumn()],'Failed grant validation left a service behind');
}
saveService($db,array_replace($fields,['id'=>'1','initial_users'=>['1']]),false);
saveConnectedService($db,array_replace($fields,['client_id'=>$client['id'],'initial_users'=>['1']]));
create_check(count(linkServicesForUser($db,1))===1&&linkServicesForUser($db,2)===[],'Editing a link did not replace grants');
create_check(count(connectedServices($db,1))===1&&connectedServices($db,2)===[],'Editing SSO did not replace grants');
$legacy=$fields;unset($legacy['initial_access_present'],$legacy['initial_users']);
saveService($db,$legacy+['id'=>'1'],false);saveConnectedService($db,$legacy+['client_id'=>$client['id']]);
create_check(count(linkServicesForUser($db,1))===1&&count(connectedServices($db,1))===1,'Saving an older form erased grants');
$db->prepare('UPDATE portal_clients SET require_admin=1 WHERE id=?')->execute([$client['id']]);
try{saveConnectedService($db,array_replace($fields,['client_id'=>$client['id'],'name'=>'Must roll back','initial_users'=>['2']]));throw new RuntimeException('Last service admin removed');}catch(InvalidArgumentException $expected){}
create_check(!$db->inTransaction(),'Failed edit left a transaction open');
$stmt=$db->prepare('SELECT name FROM portal_clients WHERE id=?');$stmt->execute([$client['id']]);create_check($stmt->fetchColumn()===$fields['name'],'Failed grant edit changed service details');$stmt->closeCursor();
create_check(count(connectedServices($db,1))===1,'Rejected admin removal changed grants');
$db->prepare('UPDATE portal_clients SET require_admin=0 WHERE id=?')->execute([$client['id']]);
saveService($db,array_replace($fields,['id'=>'1','initial_users'=>[]]),false);
saveConnectedService($db,array_replace($fields,['client_id'=>$client['id'],'initial_users'=>[]]));
create_check(linkServicesForUser($db,1)===[]&&connectedServices($db,1)===[],'Empty edit selection did not revoke grants');
saveService($db,array_replace($fields,['initial_users'=>[]]),false);
saveConnectedService($db,array_replace($fields,['initial_users'=>[]]));
create_check(linkServicesForUser($db,2)===[]&&connectedServices($db,2)===[],'Empty creation selection implicitly granted users');
echo "Service creation/edit grants, legacy forms, explicit revocation and atomic protected-admin checks passed.\n";
