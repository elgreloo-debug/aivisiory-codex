<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
use AIVisiory\Infrastructure\Db;
$dsn=(string)getenv('AIVISIORY_DSN');
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains($dsn,'dbname=aivisiory_integration_test;'))exit(77);
$dir=__DIR__.'/../../.local/db-recovery-'.bin2hex(random_bytes(6));mkdir($dir,0700);$dir=realpath($dir);$n=0;
function drCheck(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;}
function drCli(string $file):array{$lines=[];exec('php -d zend.exception_ignore_args=1 scripts/operations_schedule.php --config='.escapeshellarg($file).' --once 2>&1',$lines,$code);return [$code,implode("\n",$lines)];}
$enabled=getenv('AIVISIORY_OPERATIONS_SCHEDULE_ENABLED');$user=getenv('AIVISIORY_DB_USER');
try{
 $db=Db::connect();drCheck((int)$db->query('SELECT 1')->fetchColumn()===1,'real connection');
 // Kill only this test connection, never another worker or the server.
 $id=(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn();try{$db->exec('KILL CONNECTION '.$id);}catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1317)throw $e;}
 try{$db->query('SELECT 1');throw new RuntimeException('old connection remained live');}catch(PDOException $e){drCheck(true,'old connection lost');}
 drCheck((int)Db::connect()->query('SELECT 1')->fetchColumn()===1,'fresh connection recovers');
 $config=['version'=>1,'state_file'=>$dir.'/state.json','alert_directory'=>$dir.'/alerts','tasks'=>[['id'=>'health','interval_seconds'=>60,'enabled'=>true]]];
 $file=$dir.'/config.json';file_put_contents($file,json_encode($config));chmod($file,0600);putenv('AIVISIORY_OPERATIONS_SCHEDULE_ENABLED=YES');
 $offline=str_contains($dsn,'unix_socket=')?preg_replace('~unix_socket=[^;]+~','unix_socket='.$dir.'/missing.sock',$dsn):preg_replace('/port=\d+/','port=1',$dsn);
 drCheck($offline!==$dsn,'outage fixture changes endpoint');
 putenv('AIVISIORY_DSN='.$offline);$start=microtime(true);[$code,$text]=drCli($file);drCheck($code===1&&microtime(true)-$start<12,'bounded outage');
 $state=json_decode(file_get_contents($dir.'/state.json'),true);drCheck($state['tasks']['health']['state']==='FAILED'&&$state['tasks']['health']['error']==='BACKUP_CONNECTION_FAILED','safe durable failure');
 drCheck(is_file($dir.'/alerts/alerts.jsonl'),'health failure notification exists');$events=file($dir.'/alerts/alerts.jsonl');$notice=json_decode(end($events),true);drCheck($notice['type']==='QUEUE_ATTENTION','health connection failure emits attention');drCheck(($state['tasks']['health']['notification']['emitted']??false)===true,'health notification recorded in state');
 drCheck((string)getenv('AIVISIORY_DB_PASSWORD')===''||!str_contains($text,(string)getenv('AIVISIORY_DB_PASSWORD')),'no password output');
 // Advance only our own scheduler fixture; production task intervals are untouched.
 $state['tasks']['health']['next_at']=0;file_put_contents($dir.'/state.json',json_encode($state));putenv('AIVISIORY_DSN='.$dsn);[$code,$text]=drCli($file);
 $state=json_decode(file_get_contents($dir.'/state.json'),true);drCheck($state['tasks']['health']['state']==='SUCCEEDED','next due tick reconnects');
 $events=file($dir.'/alerts/alerts.jsonl');$notice=json_decode(end($events),true);require_once __DIR__.'/../../src/Operations/DiskHealth.php';
 $disk=AIVisiory\Operations\DiskHealth::inspect(['application'=>dirname(__DIR__,2)])['filesystems']['application']['state'];
 drCheck(!isset($notice['signal']['scheduler_health'])&&$notice['signal']['disk_state']===$disk,'scheduler failure cleared; disk measured independently');
 drCheck($notice['type']===($disk==='OK'?'QUEUE_RECOVERED':'QUEUE_ATTENTION'),'never report full recovery while disk warning persists');
 echo 'Disk '.$disk.' after database recovery'.PHP_EOL;
 [$code,$text]=drCli($file);drCheck($code===0&&json_decode($text,true)['runs']===[],'no duplicate when not due');
 putenv('AIVISIORY_DB_USER=invalid_recovery_fixture');$start=microtime(true);try{Db::connect();throw new RuntimeException('bad credentials accepted');}catch(PDOException $e){drCheck((int)($e->errorInfo[1]??0)===1045&&microtime(true)-$start<2,'auth error not retried');}
 $user===false?putenv('AIVISIORY_DB_USER'):putenv('AIVISIORY_DB_USER='.$user);
 $state['tasks']['health']=['state'=>'RUNNING','started_at'=>time()-3600];file_put_contents($dir.'/state.json',json_encode($state));[$code,$text]=drCli($file);
 $state=json_decode(file_get_contents($dir.'/state.json'),true);drCheck($state['tasks']['health']['state']==='NEEDS_REVIEW','uncertain health not replayed');
 $events=file($dir.'/alerts/alerts.jsonl');$notice=json_decode(end($events),true);drCheck(($notice['signal']['scheduler_health']??null)==='NEEDS_REVIEW','uncertain health emits safe alert');
 $count=count($events);drCli($file);drCheck(count(file($dir.'/alerts/alerts.jsonl'))===$count,'uncertain health alert deduplicated');
 echo "PASS $n real health failure/recovery/uncertainty checks; no business writes or shared server interruption\n";
}finally{
 putenv('AIVISIORY_DSN='.$dsn);$user===false?putenv('AIVISIORY_DB_USER'):putenv('AIVISIORY_DB_USER='.$user);$enabled===false?putenv('AIVISIORY_OPERATIONS_SCHEDULE_ENABLED'):putenv('AIVISIORY_OPERATIONS_SCHEDULE_ENABLED='.$enabled);
 foreach(glob($dir.'/alerts/*')?:[] as $p)if(is_file($p))unlink($p);if(is_dir($dir.'/alerts'))rmdir($dir.'/alerts');foreach(glob($dir.'/*')?:[] as $p)if(is_file($p))unlink($p);rmdir($dir);
}
