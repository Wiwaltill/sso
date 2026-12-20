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
create_check(count(linkServicesForUser($db,2))===1&&linkServicesForUser($db,1)===[],'Editing a link unexpectedly changed grants');
create_check(count(connectedServices($db,2))===1&&connectedServices($db,1)===[],'Editing SSO unexpectedly changed grants');
saveService($db,array_replace($fields,['initial_users'=>[]]),false);
$empty=saveConnectedService($db,array_replace($fields,['initial_users'=>[]]));
create_check(count(linkServicesForUser($db,2))===1&&count(connectedServices($db,2))===1,'Empty selection implicitly granted users');
echo "Initial link/SSO grants, duplicate selection, failed creation and preserved edit grants passed.\n";
