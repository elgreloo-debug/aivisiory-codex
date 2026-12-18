<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/StorageAlert.php';
use AIVisiory\Operations\StorageAlert as A;
if(getenv('AIVISIORY_OWN_ALERT_FAULT')!=='YES')exit(77);
if(disk_total_space('/tmp')!==16777216.0||!preg_match('~^[^ ]+ /tmp tmpfs ~m',(string)file_get_contents('/proc/mounts')))exit(77);
$dir='/tmp/own-alert-'.bin2hex(random_bytes(8));mkdir($dir,0700);$filler='/tmp/own-alert-full-'.bin2hex(random_bytes(8));$n=0;
function af(bool $b,string $why):void{global $n;if(!$b)throw new RuntimeException($why);$n++;}
function cliAlert(string $dir):array{
 $p=proc_open([PHP_BINARY,'-d','zend.exception_ignore_args=1',__DIR__.'/../scripts/web_storage_health.php','--alerts='.$dir],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);return [$code,json_decode($out,true,16,JSON_THROW_ON_ERROR),$err];
}
function failure(array $r,string $why):void{af($r[0]===2&&$r[1]===['state'=>'UNKNOWN','requires_attention'=>true,'alert_error'=>'LOCAL_STORAGE_ALERT_UNAVAILABLE'],$why);af(!str_contains($r[2],'SYNTHETIC_PRIVATE_ALERT_VALUE'),'secret absent from stderr');}
try{
 af(A::record($dir,['state'=>'OK'])['emitted'],'initial own state');$state=$dir.'/web-storage-state.json';$valid=file_get_contents($state);
 failure(cliAlert($dir.'/missing'),'unavailable directory sanitized');
 chmod($dir,0500);failure(cliAlert($dir),'unwritable directory sanitized');chmod($dir,0700);
 $corrupt='corrupt:SYNTHETIC_PRIVATE_ALERT_VALUE';file_put_contents($state,$corrupt);failure(cliAlert($dir),'corrupt state sanitized');af(file_get_contents($state)===$corrupt,'corrupt state not silently destroyed');file_put_contents($state,$valid);
 $file=fopen($filler,'xb');chmod($filler,0600);$chunk=str_repeat('x',1048576);while(($bytes=@fwrite($file,$chunk))!==false&&$bytes>0){}fclose($file);unset($chunk);clearstatcache();af(disk_free_space('/tmp')===0.0,'own tmpfs completely full');
 failure(cliAlert($dir),'real ENOSPC sanitized');af(file_get_contents($state)===$valid,'full storage preserves previous state');
 unlink($filler);clearstatcache();af(disk_free_space('/tmp')>8388608,'own filler removed and space recovered');
 af(A::record($dir,['state'=>'LOW','bytes_low'=>true,'secret'=>'SYNTHETIC_PRIVATE_ALERT_VALUE'])['emitted'],'warning after explicit repair');af(A::record($dir,['state'=>'OK'])['emitted'],'recovery emitted');af(!A::record($dir,['state'=>'OK'])['emitted'],'recovery deduplicated');
 $text=file_get_contents($dir.'/web-storage-alerts.jsonl');af(!str_contains($text,'SYNTHETIC_PRIVATE_ALERT_VALUE'),'private sample never logged');$rows=array_map(fn($l)=>json_decode($l,true),file($dir.'/web-storage-alerts.jsonl',FILE_IGNORE_NEW_LINES));af(array_slice(array_column($rows,'type'),-2)===['WEB_STORAGE_LOW','WEB_STORAGE_RECOVERED'],'warning recovery order');
 foreach(glob($dir.'/*') as $path)af((fileperms($path)&0777)===0600,'private permissions preserved');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own isolated16MiBtmpfs:unavailable/unwritable/corrupt/full storage,sanitizedCLI and recovery;no actual operator spool or user data touched']).PHP_EOL;
}finally{if(is_file($filler))unlink($filler);chmod($dir,0700);foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);}
