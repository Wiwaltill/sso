<?php
declare(strict_types=1);
foreach(['local','auth','sessions','service-sessions'] as $file)require __DIR__.'/../src/'.$file.'.php';
function check(bool $ok):void{if(!$ok)throw new RuntimeException('Service session regression');}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,password TEXT,active INTEGER)');
$db->exec("INSERT INTO users VALUES(1,'password-hash',1)");
ProductionPortal\initializeRememberedLogins($db);ProductionPortal\initializeSessions($db);
$account=['id'=>1,'password'=>'password-hash'];$_SESSION=['expires'=>time()+1800];
ProductionPortal\registerPortalSession($db,$account);$first=$_SESSION['portal_session'];
$code=ProductionPortal\token();ProductionPortal\bindServiceCode($db,$code,'service',1);
check(ProductionPortal\serviceCodeSession($db,$code,'service')===$first);check(ProductionPortal\serviceCodeSession($db,$code,'other')===null);
$one=ProductionPortal\issueServiceTicket($db,'service','key-hash',$account,$first,time()+3600);
ProductionPortal\registerPortalSession($db,$account);$second=$_SESSION['portal_session'];
$two=ProductionPortal\issueServiceTicket($db,'service','key-hash',$account,$second,time()+3600);
check($one!==$two);check(ProductionPortal\validServiceTicket($db,'service','key-hash',$account,$one));
check(!ProductionPortal\validServiceTicket($db,'other','key-hash',$account,$one));
check(!ProductionPortal\validServiceTicket($db,'service','wrong-key',$account,$one));
ProductionPortal\revokePortalSessions($db,1,$first);
check(!ProductionPortal\validServiceTicket($db,'service','key-hash',$account,$one));
check(ProductionPortal\validServiceTicket($db,'service','key-hash',$account,$two));
check(!ProductionPortal\validServiceTicket($db,'service','key-hash',['id'=>1,'password'=>'changed'],$two));
ProductionPortal\revokePortalSessions($db,1,$second);
check(!ProductionPortal\validServiceTicket($db,'service','key-hash',$account,$two));
echo "PASS portal logout revokes its tool tickets, preserves other devices and rejects wrong identity/key/password\n";
