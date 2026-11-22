<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/PrivateOperationsPath.php';
/** Local deduplicated signal only: never writes exception text, paths, keys or SQL. */
final class BackupAlert {
 public static function safeCode(string $code):string{
  $known=['BACKUP_FAILED','BACKUP_AUTHENTICATION_FAILED','BACKUP_CHECKSUM_MISMATCH','INVALID_BACKUP_MANIFEST','BACKUP_RECORD_LIMIT','STREAM_BACKUP_TOO_LARGE','BACKUP_TOO_LARGE','BACKUP_ROW_LIMIT','BACKUP_TABLE_LIMIT','UNSUPPORTED_BACKUP_OBJECT','UNSUPPORTED_BACKUP_TABLE','BACKUP_SCHEMA_CHANGED','BACKUP_ROTATION_BUSY','BACKUP_ROTATION_REMOVE_FAILED','BACKUP_DIRECTORY_UNAVAILABLE','BACKUP_CREATE_FAILED','BACKUP_WRITE_FAILED','BACKUP_SYNC_FAILED','BACKUP_MANIFEST_WRITE_FAILED','BACKUP_MEMORY_BUDGET','BACKUP_KEY_REQUIRED','PRIVATE_BACKUP_KEY_REQUIRED','SODIUM_SECRETSTREAM_REQUIRED','BACKUP_CONNECTION_FAILED','BACKUP_NEEDS_REVIEW'];return in_array($code,$known,true)?$code:'BACKUP_FAILED';
 }
 public static function record(string $directory,array $entry):array{
  PrivateOperationsPath::directory($directory,true);if(!is_dir($directory)&&!mkdir($directory,0700,true))throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');
  foreach(['backup-alert.lock','backup-alert-state.json','backup-alerts.jsonl','backup-alerts.previous.jsonl'] as $name)PrivateOperationsPath::file($directory.'/'.$name);
  $lock=fopen($directory.'/backup-alert.lock','c');if(!$lock)throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');if(!chmod($directory.'/backup-alert.lock',0600)||!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');}
  try{
   $failed=($entry['state']??'FAILED')!=='SUCCEEDED';$unverified=($entry['result']['requires_attention']??false)===true;$signal=['state'=>$failed?'FAILED':($unverified?'UNVERIFIED':'OK'),'code'=>$failed?self::safeCode($entry['error']??'BACKUP_FAILED'):null,'unverified_count'=>$unverified?min(1000,count($entry['result']['unverified_preserved']??[])):0];
   $digest=hash('sha256',json_encode($signal,JSON_THROW_ON_ERROR));$path=$directory.'/backup-alert-state.json';$old=null;if(is_file($path)){if(filesize($path)>4096)throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');$old=json_decode(file_get_contents($path),true);}if(($old['digest']??null)===$digest)return ['emitted'=>false,'requires_attention'=>$failed||$unverified];
   $type=$failed?'BACKUP_FAILED':($unverified?'BACKUP_UNVERIFIED':(($old['state']??'OK')!=='OK'?'BACKUP_RECOVERED':'BACKUP_OK'));$event=['at'=>gmdate('c'),'type'=>$type,'signal'=>$signal];$log=$directory.'/backup-alerts.jsonl';if(is_file($log)&&filesize($log)>1048576&&!rename($log,$directory.'/backup-alerts.previous.jsonl'))throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');
   if(file_put_contents($log,json_encode($event,JSON_THROW_ON_ERROR)."\n",FILE_APPEND)===false)throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');chmod($log,0600);$temp=tempnam($directory,'.backup-alert-');if(!$temp)throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');chmod($temp,0600);
   try{if(file_put_contents($temp,json_encode(['digest'=>$digest,'state'=>$signal['state']],JSON_THROW_ON_ERROR))===false||!rename($temp,$path))throw new \RuntimeException('LOCAL_ALERT_WRITE_FAILED');}finally{if(is_file($temp))unlink($temp);}
   return ['emitted'=>true,'requires_attention'=>$failed||$unverified,'type'=>$type];
  }finally{flock($lock,LOCK_UN);fclose($lock);}
 }
}
