<?php
declare(strict_types=1);
$module=$argv[1]??__DIR__.'/../src/portal-updater';
require $module.'/controller.php';
$root=sys_get_temp_dir().'/portal-storage-'.bin2hex(random_bytes(8));mkdir($root.'/public',0700,true);
register_shutdown_function(static function()use($root):void{
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $p)$p->isDir()?rmdir($p->getPathname()):unlink($p->getPathname());rmdir($root);
});
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
file_put_contents($root.'/version.json','{"version":"1.0.0","php_min":"8.2"}');
$config=['root'=>$root,'webroot'=>$root.'/public','state'=>$root.'/.portal-updater','repository'=>'Wiwaltill/sso','manifest'=>'version.json','is_admin'=>true,'csrf_name'=>'csrf','csrf'=>'fixture'];
$_SERVER=['DOCUMENT_ROOT'=>$root.'/public','REQUEST_METHOD'=>'GET'];$_SESSION=[];
$state=PortalSuiteUpdater\run($config);check($state['ready']&&$state['error']===''&&!file_exists($config['state']),'Updater GET created private storage');
$release=PortalSuiteUpdater\update_release(static fn($path)=>$path==='releases/latest'?['tag_name'=>'v2.0.0']:['object'=>['type'=>'commit','sha'=>str_repeat('a',40)]]);
check(!file_exists($config['state']),'Release lookup created persistent storage');
$state=PortalSuiteUpdater\run($config);check(($state['release']['sha']??null)===$release['sha'],'Session-only release result was lost');
$_SERVER['REQUEST_METHOD']='POST';$_POST=['csrf'=>'fixture','suite_action'=>'install','confirmed'=>'0'];
$state=PortalSuiteUpdater\run($config);check($state['error']!==''&&!file_exists($config['state']),'Unconfirmed install created directories');
foreach([$root.'-outside',$root.'/public/unsafe'] as $invalid){
 $bad=$config;$bad['state']=$invalid;$state=PortalSuiteUpdater\run($bad);check(!$state['ready']&&!file_exists($invalid),'Unsafe or external state created');
}
PortalSuiteUpdater\options($config);PortalSuiteUpdater\update_directory('update-work');
check(is_dir($config['state'].'/update-work')&&!is_dir($config['state'].'/update-backups'),'Work staging should not create backup archives');
echo "PASS lazy private updater storage, session-only checks, rejected unconfirmed/public/external writes\n";
