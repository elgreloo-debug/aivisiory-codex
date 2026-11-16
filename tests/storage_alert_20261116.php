<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/StorageAlert.php';
use AIVisiory\Operations\StorageAlert as A;
$dir=sys_get_temp_dir().'/own-storage-alert-'.bin2hex(random_bytes(8));mkdir($dir,0700);$n=0;
function sa(bool $v):void{global $n;if(!$v)throw new RuntimeException('STORAGE_ALERT_TEST_'.$n);$n++;}
try{
 $ok=['state'=>'OK'];$low=['state'=>'LOW','bytes_low'=>true,'secret'=>'never-persist-this','path'=>'/private/secret','exception'=>'SQL password'];
 sa(A::record($dir,$ok)['emitted']);sa(A::record($dir,$low)['emitted']);sa(!A::record($dir,$low)['emitted']);
 sa(A::record($dir,['state'=>'UNKNOWN'])['requires_attention']);sa(!A::record($dir,['state'=>'UNKNOWN'])['emitted']);sa(A::record($dir,$ok)['emitted']);
 $text=file_get_contents($dir.'/web-storage-alerts.jsonl');sa(!str_contains($text,'never-persist-this')&&!str_contains($text,'/private')&&!str_contains($text,'SQL password'));
 $events=array_map(fn($s)=>json_decode($s,true),file($dir.'/web-storage-alerts.jsonl',FILE_IGNORE_NEW_LINES));sa(array_column($events,'type')===['WEB_STORAGE_OK','WEB_STORAGE_LOW','WEB_STORAGE_UNKNOWN','WEB_STORAGE_RECOVERED']);
 foreach(glob($dir.'/*') as $file)sa((fileperms($file)&0777)===0600);
 $file=$dir.'/web-storage-state.json';file_put_contents($file,'corrupt');try{A::record($dir,$ok);throw new LogicException('corrupt state accepted');}catch(JsonException|RuntimeException $e){sa(file_get_contents($file)==='corrupt');}
 unlink($file);symlink('/etc/passwd',$file);try{A::record($dir,$ok);throw new LogicException('symlink accepted');}catch(InvalidArgumentException $e){sa(is_link($file));}unlink($file);
 $held=fopen($dir.'/web-storage.lock','c');flock($held,LOCK_EX);try{A::record($dir,$ok);throw new LogicException('busy lock accepted');}catch(RuntimeException $e){sa($e->getMessage()==='LOCAL_STORAGE_ALERT_BUSY');}finally{flock($held,LOCK_UN);fclose($held);}
 file_put_contents($dir.'/web-storage-alerts.jsonl',str_repeat(' ',1048577));A::record($dir,$ok);clearstatcache();sa(filesize($dir.'/web-storage-alerts.previous.jsonl')===1048577&&filesize($dir.'/web-storage-alerts.jsonl')<1024);
 echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
}finally{foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);}
