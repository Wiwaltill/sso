<?php
declare(strict_types=1);
require $argv[1]??__DIR__.'/../src/portal-updater/cleanup.php';
use PortalSuiteMaintenance\Cleanup;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function entry(string $bytes):array{
    $chunks=[];if($bytes==='')$chunks[] = hash('sha256','');
    for($i=0;$i<strlen($bytes);$i+=Cleanup::CHUNK)$chunks[]=hash('sha256',substr($bytes,$i,Cleanup::CHUNK));
    return ['sha256'=>hash('sha256',$bytes),'size'=>strlen($bytes),'chunks'=>$chunks];
}
function manifest(string $file,array $files,array $retired=[]):string{
    ksort($files);ksort($retired);
    $data=['schema'=>1,'repository'=>'Wiwaltill/fixture','scope'=>['app/','public/'],'protected'=>['public/uploads/'],'files'=>$files,'retired'=>$retired];
    $generation=hash('sha256',json_encode($data,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));$data['generation']=$generation;
    file_put_contents($file,Cleanup::PREFIX.base64_encode(json_encode($data,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)).Cleanup::SUFFIX);return $generation;
}
function run(array $config,int &$clock,int $ticks=100):array{
    $result=[];for($i=0;$i<$ticks;$i++){
        $clock+=10;clearstatcache();$result=Cleanup::tick($config,$clock,['chunks'=>2,'seconds'=>1]);
        if(($result['phase']??'')==='done')break;
    }return $result;
}
$root=sys_get_temp_dir().'/portal-cleanup-'.bin2hex(random_bytes(8));
mkdir($root.'/app',0700,true);mkdir($root.'/public/uploads',0700,true);mkdir($root.'/private-state',0700);
$file=$root.'/app/program-files.php';$clock=time()+10000;
$config=['root'=>$root,'webroot'=>$root.'/public','state'=>$root.'/private-state','manifest'=>$file];
try{
    file_put_contents($root.'/rename-probe-a','probe');$before=lstat($root.'/rename-probe-a');rename($root.'/rename-probe-a',$root.'/private-state/rename-probe-b');clearstatcache();$after=lstat($root.'/private-state/rename-probe-b');
    $stableRename=$before['dev']===$after['dev']&&$before['ino']===$after['ino'];unlink($root.'/private-state/rename-probe-b');
    $large=str_repeat('synthetic program ',10000);
    file_put_contents($root.'/app/current.php','old');file_put_contents($root.'/app/large.js',$large);
    file_put_contents($root.'/app/obsolete.php','owned-old');file_put_contents($root.'/app/operator.php','private operator extension');
    file_put_contents($root.'/config.local.php','configuration must survive');file_put_contents($root.'/public/uploads/contact.json','user data');
    file_put_contents($root.'/app/config.local.php','nested configuration must survive');
    $first=['app/current.php'=>entry('old'),'app/large.js'=>entry($large),'app/obsolete.php'=>entry('owned-old')];
    manifest($file,$first);
    $clock+=10;$batch=Cleanup::tick($config,$clock,['chunks'=>1,'seconds'=>1]);
    check(($batch['index']??null)===1,'Worker did not respect the batch limit');
    check(Cleanup::tick($config,$clock)['phase']==='throttled','Repeated requests bypassed throttling');
    check(run($config,$clock)['phase']==='done','Initial baseline did not complete');
    check(is_file($root.'/app/obsolete.php'),'First baseline removed a program file');
    $report=json_decode(file_get_contents($root.'/private-state/cleanup/inventory.json'),true);
    check(isset($report['app/operator.php'])&&!str_contains(file_get_contents($root.'/private-state/cleanup/inventory.json'),'private operator extension'),'Unknown files must be logged without reading their content');
    $newLarge=substr($large,0,-1).'Z';
    $next=['app/current.php'=>entry('new'),'app/large.js'=>entry($newLarge)];
    manifest($file,$next,['app/obsolete.php'=>[entry('owned-old')]]);
    check(run($config,$clock,5)['phase']!=='done'&&is_file($root.'/app/obsolete.php'),'Incomplete FTP upload removed old code');
    file_put_contents($root.'/app/current.php','new');
    run($config,$clock,20);check(is_file($root.'/app/obsolete.php'),'Incomplete last chunk was ignored');
    file_put_contents($root.'/app/large.js',$newLarge);
    // First complete pass is insufficient; enforce the quiet interval and a second pass.
    for($i=0;$i<20;$i++){$clock+=10;clearstatcache();$s=Cleanup::tick($config,$clock,['chunks'=>8,'seconds'=>1]);if(($s['phase']??'')==='quiet')break;}
    check(($s['phase']??'')==='quiet'&&is_file($root.'/app/obsolete.php'),'Quiet period missing: '.json_encode($s).' '.file_get_contents($root.'/private-state/cleanup/progress.json'));
    $clock+=20;Cleanup::tick($config,$clock,['seconds'=>1]);check(is_file($root.'/app/obsolete.php'),'Early request bypassed quiet period');
    file_put_contents($root.'/app/current.php','late-change');
    run($config,$clock,30);check(is_file($root.'/app/obsolete.php'),'A change after the first verification was ignored');
    file_put_contents($root.'/app/current.php','new');
    check(run($config,$clock)['phase']==='done','Complete upload did not finish cleanup');
    check($stableRename?!file_exists($root.'/app/obsolete.php'):file_get_contents($root.'/app/obsolete.php')==='owned-old','Known obsolete code was not safely handled');
    $journal=json_decode(file_get_contents($root.'/private-state/cleanup/quarantine.json'),true);$saved=array_key_first($journal);
    check($journal[$saved]['path']==='app/obsolete.php','Private recovery record missing');
    if($stableRename)check(file_get_contents($root.'/private-state/cleanup/quarantine/'.$saved)==='owned-old'&&$journal[$saved]['state']==='quarantined','Private recovery copy missing');
    else check($journal[$saved]['state']==='changed_preserved','Unstable rename semantics must fail closed');
    check(file_get_contents($root.'/app/operator.php')==='private operator extension','Unknown operator file changed');
    check(file_get_contents($root.'/config.local.php')==='configuration must survive'&&file_get_contents($root.'/app/config.local.php')==='nested configuration must survive'&&file_get_contents($root.'/public/uploads/contact.json')==='user data','Protected data changed');
    // Locally changed old code remains in place even when its path is known.
    file_put_contents($root.'/app/modified.php','customized');
    manifest($file,$next,['app/modified.php'=>[entry('canonical')]]);
    check(run($config,$clock)['phase']==='done'&&file_get_contents($root.'/app/modified.php')==='customized','Modified retired file removed');
    file_put_contents($root.'/app/reintroduced.php','present');
    manifest($file,$next+['app/reintroduced.php'=>entry('present')],['app/reintroduced.php'=>[entry('present')]]);
    check(run($config,$clock)['phase']==='done'&&is_file($root.'/app/reintroduced.php'),'Reintroduced current program file was retired');
    // Symlinks and protected-path ownership claims never authorize deletion.
    symlink($root.'/config.local.php',$root.'/app/alias.php');
    manifest($file,$next,['app/alias.php'=>[entry('configuration must survive')]]);
    check(run($config,$clock)['phase']==='done'&&is_link($root.'/app/alias.php'),'Symlink followed or removed');
    manifest($file,$next,['public/uploads/contact.json'=>[entry('user data')]]);
    run($config,$clock,2);$rejected=json_decode(file_get_contents($root.'/private-state/cleanup/progress.json'),true);
    check(($rejected['reason']??'')==='manifest_invalid'&&is_file($root.'/public/uploads/contact.json'),'Protected-path manifest accepted');
    manifest($file,$next,['app/modified.php'=>[entry('canonical')]]);
    file_put_contents($root.'/private-state/update-in-progress.json','{}');
    check(Cleanup::tick($config,$clock+100)['phase']==='updater_busy','Cleanup raced an updater');unlink($root.'/private-state/update-in-progress.json');
    $lock=fopen($root.'/private-state/update.lock','c');flock($lock,LOCK_EX);
    check(Cleanup::tick($config,$clock+100)['phase']==='busy','Concurrent cleanup/updater lock ignored');flock($lock,LOCK_UN);fclose($lock);
    mkdir($root.'/unowned-state',0700);mkdir($root.'/unowned-state/cleanup',0700);file_put_contents($root.'/unowned-state/cleanup/progress.json','operator-state');
    $unowned=$config;$unowned['state']=$root.'/unowned-state';check(Cleanup::tick($unowned,$clock)['phase']==='disabled'&&file_get_contents($root.'/unowned-state/cleanup/progress.json')==='operator-state','Unowned private directory was overwritten');
    $unsafe=$config;$unsafe['state']=$root.'/public/unsafe';check(Cleanup::tick($unsafe,$clock)['phase']==='disabled'&&!file_exists($root.'/public/unsafe'),'Public state directory accepted');
    $_SERVER['DOCUMENT_ROOT']=$root;check(Cleanup::tick($config,$clock)['phase']==='disabled','Actual document root was ignored');unset($_SERVER['DOCUMENT_ROOT']);
    check(!Cleanup::path('../config.local.php')&&!Cleanup::path('/etc/passwd')&&!Cleanup::path('app/../../file.php'),'Traversal accepted');
    $budgetRoot=$root.'/budget-fixture';mkdir($budgetRoot.'/app',0700,true);mkdir($budgetRoot.'/public',0700,true);
    $budgetBytes=str_repeat('x',Cleanup::CHUNK*32);file_put_contents($budgetRoot.'/app/large.js',$budgetBytes);
    manifest($budgetRoot.'/app/program-files.php',['app/large.js'=>entry($budgetBytes)]);
    $budget=Cleanup::tick(['root'=>$budgetRoot,'webroot'=>$budgetRoot.'/public','state'=>$budgetRoot.'/private','manifest'=>$budgetRoot.'/app/program-files.php'],$clock);
    check(($budget['index']??-1)===0&&($budget['slot']['chunk']??0)>0&&$budget['slot']['chunk']<=8,'Default cleanup read more than eight chunks');
    $missing=$config;$missing['state']=$root.'/never-needed';$missing['manifest']=$root.'/missing-inventory.php';
    check(Cleanup::tick($missing,$clock)['phase']==='awaiting_manifest'&&!file_exists($missing['state']),'Missing inventory created unnecessary state');
    $outside=$config;$outside['state']=$root.'-outside';check(Cleanup::tick($outside,$clock)['phase']==='disabled'&&!file_exists($outside['state']),'External cleanup state accepted');
    // A completed generation must stay idle even after the former six-hour rescan deadline.
    $done=['generation'=>Cleanup::decode($file)['generation'],'phase'=>'done'];file_put_contents($root.'/private-state/cleanup/progress.json',json_encode($done));
    @touch($root.'/private-state/cleanup/next-run',0);$clock+=86400;
    check(Cleanup::tick($config,$clock)['phase']==='done','Unchanged generation restarted its full scan');
    echo "PASS complete-upload proof, quiet period, chunked batches, private quarantine or conservative recovery, changed/unknown preservation, protected data, symlinks, updater locks and private-state guards\n";
}finally{
    $remove=static function(string $p)use(&$remove):void{if(is_link($p)||!is_dir($p)){if(file_exists($p)||is_link($p))unlink($p);return;}foreach(new FilesystemIterator($p) as $f)$remove($f->getPathname());rmdir($p);};$remove($root);
}
