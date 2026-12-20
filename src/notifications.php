<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;

function initializeConnectedNotifications(PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_notifications (client_id TEXT PRIMARY KEY, url TEXT NOT NULL, token TEXT NOT NULL, event TEXT, attempted INTEGER NOT NULL DEFAULT 0)');
}
function registerConnectedNotification(PDO $db,string $id,string $callback,mixed $url,mixed $token): bool {
    if(!is_string($url)||!is_string($token)||!validToken($token)||!str_ends_with($callback,'/portal-login')||$url!==substr($callback,0,-strlen('portal-login')).'portal-sync')return false;
    initializeConnectedNotifications($db);
    $db->prepare('INSERT INTO portal_client_notifications (client_id,url,token) VALUES (?,?,?) ON CONFLICT(client_id) DO UPDATE SET url=excluded.url,token=excluded.token')->execute([$id,$url,$token]);return true;
}
function queueConnectedNotification(PDO $db,?string $id=null): void {
    initializeConnectedNotifications($db);
    if($id!==null)$db->prepare('UPDATE portal_client_notifications SET event=?,attempted=0 WHERE client_id=?')->execute([token(),$id]);
    else foreach($db->query('SELECT client_id FROM portal_client_notifications')->fetchAll(PDO::FETCH_COLUMN) as $client)queueConnectedNotification($db,$client);
}
function sendConnectedNotification(array $row,string $issuer): bool {
    if(!function_exists('curl_init')||!defined('FILTER_FLAG_GLOBAL_RANGE'))return false;
    $p=parse_url($row['url']);
    if(!filter_var($row['url'],FILTER_VALIDATE_URL)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||isset($p['query'])||($p['port']??443)!==443||preg_match('/[\\\\\x00-\x20]/',$row['url']))return false;
    $records=@dns_get_record($p['host'],DNS_A|DNS_AAAA);$ips=[];
    foreach($records?:[] as $r){$ip=$r['ip']??$r['ipv6']??null;if(!$ip)continue;if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)||str_starts_with(strtolower($ip),'::ffff:'))return false;$ips[]=str_contains($ip,':')?'['.$ip.']':$ip;}
    if(!$ips)return false;
    $h=curl_init($row['url']);if(!$h)return false;
    try{
        curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['issuer'=>$issuer,'client_id'=>$row['client_id'],'event'=>$row['event']],JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Portal-Notify: '.$row['token']],CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_RESOLVE=>[$p['host'].':443:'.implode(',',$ips)],CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>3,CURLOPT_WRITEFUNCTION=>static fn($h,$chunk)=>strlen($chunk)]);
        $ok=curl_exec($h);return $ok!==false&&in_array((int)curl_getinfo($h,CURLINFO_RESPONSE_CODE),[200,202,204],true);
    }finally{curl_close($h);}
}
function dispatchConnectedNotifications(PDO $db,string $issuer,?callable $send=null): void {
    if($db->inTransaction())return;
    initializeConnectedNotifications($db);$send??=__NAMESPACE__.'\\sendConnectedNotification';
    $stmt=$db->prepare('SELECT n.* FROM portal_client_notifications n JOIN portal_clients c ON n.client_id=c.id WHERE n.event IS NOT NULL AND n.attempted < ? LIMIT 3');$stmt->execute([time()-60]);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);$stmt->closeCursor();
    foreach($rows as $row){
        $db->prepare('UPDATE portal_client_notifications SET attempted=? WHERE client_id=? AND event=?')->execute([time(),$row['client_id'],$row['event']]);
        try{$ok=$send($row,$issuer);}catch(\Throwable $e){$ok=false;}
        if($ok)$db->prepare('UPDATE portal_client_notifications SET event=NULL WHERE client_id=? AND event=?')->execute([$row['client_id'],$row['event']]);
    }
}
