<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/PrivateOperationsPath.php';
/** Private local state-transition spool; no arbitrary metrics,paths or exception text. */
final class StorageAlert {
 public static function record(string $directory,array $sample):array {
  PrivateOperationsPath::directory($directory);
  $names=['web-storage.lock','web-storage-state.json','web-storage-alerts.jsonl','web-storage-alerts.previous.jsonl'];
  foreach($names as $name)PrivateOperationsPath::file($directory.'/'.$name);
  $state=in_array($sample['state']??null,['OK','LOW','UNKNOWN'],true)?$sample['state']:'UNKNOWN';
  $signal=['state'=>$state,'bytes_low'=>$state==='LOW'&&($sample['bytes_low']??false)===true,'inodes_low'=>$state==='LOW'&&($sample['inodes_low']??false)===true];
  $digest=hash('sha256',json_encode($signal,JSON_THROW_ON_ERROR));
  $lock=@fopen($directory.'/web-storage.lock','c');
  if(!$lock)throw new \RuntimeException('LOCAL_STORAGE_ALERT_UNAVAILABLE');
  chmod($directory.'/web-storage.lock',0600);
  if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new \RuntimeException('LOCAL_STORAGE_ALERT_BUSY');}
  try{
   $file=$directory.'/web-storage-state.json';$old=null;
   if(is_file($file)){
    if(filesize($file)>4096)throw new \RuntimeException('LOCAL_STORAGE_ALERT_UNAVAILABLE');
    $old=json_decode((string)@file_get_contents($file),true,8,JSON_THROW_ON_ERROR);
    if(!is_array($old)||!is_string($old['digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$old['digest'])||!in_array($old['state']??null,['OK','LOW','UNKNOWN'],true))throw new \RuntimeException('LOCAL_STORAGE_ALERT_UNAVAILABLE');
   }
   if(($old['digest']??null)===$digest)return ['emitted'=>false,'requires_attention'=>$state!=='OK'];
   $type=$state==='OK'?(($old['state']??'OK')==='OK'?'WEB_STORAGE_OK':'WEB_STORAGE_RECOVERED'):($state==='LOW'?'WEB_STORAGE_LOW':'WEB_STORAGE_UNKNOWN');
   $event=['at'=>gmdate('c'),'type'=>$type,'signal'=>$signal];$log=$directory.'/web-storage-alerts.jsonl';
   clearstatcache(true,$log);
   if(is_file($log)&&filesize($log)>1048576&&!@rename($log,$directory.'/web-storage-alerts.previous.jsonl'))throw new \RuntimeException('LOCAL_STORAGE_ALERT_UNAVAILABLE');
   $line=json_encode($event,JSON_THROW_ON_ERROR).PHP_EOL;
   if(@file_put_contents($log,$line,FILE_APPEND)!==strlen($line))throw new \RuntimeException('LOCAL_STORAGE_ALERT_UNAVAILABLE');
   chmod($log,0600);$temp=@tempnam($directory,'.web-storage-');
   if($temp===false)throw new \RuntimeException('LOCAL_STORAGE_ALERT_UNAVAILABLE');
   chmod($temp,0600);
   try{
    $stateJson=json_encode(['digest'=>$digest,'state'=>$state],JSON_THROW_ON_ERROR);
    if(@file_put_contents($temp,$stateJson)!==strlen($stateJson)||!@rename($temp,$file))throw new \RuntimeException('LOCAL_STORAGE_ALERT_UNAVAILABLE');
   }finally{if(is_file($temp))unlink($temp);}
   return ['emitted'=>true,'requires_attention'=>$state!=='OK'];
  }finally{flock($lock,LOCK_UN);fclose($lock);}
 }
}
