<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/AlertSpool.php';
use AIVisiory\Operations\AlertSpool as Alerts;
function verifyAlert(bool $pass):void{if(!$pass)throw new RuntimeException('Alert integrity failure');}
$dir=sys_get_temp_dir().'/queue-alert-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try{
    $log="$dir/alerts.jsonl";
    $state="$dir/last.sha256";
    mkdir($state);
    try{
        @Alerts::record($dir,['requires_attention'=>true]);
        throw new LogicException('Failed state rename reported as success');
    }catch(RuntimeException $e){verifyAlert($e->getMessage()==='ALERT_WRITE_FAILED');}
    rmdir($state);
    verifyAlert(!is_file($log)||filesize($log)===0);
    foreach([['disk'=>['filesystems'=>[]]],['scheduler_health'=>'FAILED'],['review_required'=>1],
        ['terminal_unreconciled'=>1],['stale_running'=>1],['oldest_pending_seconds'=>901]] as $health){
        $health['private']='SYNTHETIC_VALUE';
        verifyAlert(Alerts::record($dir,$health)===['emitted'=>true,'requires_attention'=>true]);
        verifyAlert(Alerts::record($dir,$health)===['emitted'=>false,'requires_attention'=>true]);
    }
    verifyAlert(Alerts::record($dir,['requires_attention'=>false])===['emitted'=>true,'requires_attention'=>false]);
    $lines=file($log);
    verifyAlert(count($lines)===7&&!str_contains(implode('',$lines),'SYNTHETIC_VALUE'));
    foreach($lines as $i=>$line)verifyAlert(json_decode($line,true,32,JSON_THROW_ON_ERROR)['type']===($i===6?'QUEUE_RECOVERED':'QUEUE_ATTENTION'));
    $prior=file_get_contents($state);
    file_put_contents($log,str_repeat('x',1048577));
    mkdir("$dir/alerts.previous.jsonl");
    try{
        @Alerts::record($dir,['requires_attention'=>true]);
        throw new LogicException('Failed rotation reported as success');
    }catch(RuntimeException $e){verifyAlert($e->getMessage()==='ALERT_WRITE_FAILED');}
    verifyAlert(file_get_contents($state)===$prior);
    echo "PASS failed rename, rotation, six alerts, deduplication, recovery and privacy\n";
}finally{
    foreach(glob("$dir/*") as $p)is_dir($p)?rmdir($p):unlink($p);
    rmdir($dir);
}
