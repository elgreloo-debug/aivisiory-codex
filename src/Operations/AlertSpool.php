<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
/** Local operator alert spool; no email/network delivery. One writer at a time. */
final class AlertSpool {
 public static function record(string $directory,array $health):array {
  if(!is_dir($directory)&&!mkdir($directory,0700,true))throw new \RuntimeException('ALERT_DIRECTORY_UNAVAILABLE');
  $real=realpath($directory);$public=realpath(__DIR__.'/../../public');if($real===false||$public===false||$real===$public||str_starts_with($real,$public.DIRECTORY_SEPARATOR))throw new \InvalidArgumentException('PRIVATE_ALERT_DIRECTORY_REQUIRED');
  chmod($real,0700);$lock=fopen($real.'/tick.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new \RuntimeException('ALERT_LOCK_FAILED');chmod($real.'/tick.lock',0600);
  try{
   $signal=['requires_attention'=>($health['requires_attention']??false)===true,'stale_running'=>(int)($health['stale_running']??0),'terminal_unreconciled'=>(int)($health['terminal_unreconciled']??0),'review_required'=>(int)($health['review_required']??0),'queue_backlog'=>($health['oldest_pending_seconds']??0)>900];
   if(isset($health['scheduler_health']))$signal['scheduler_health']=in_array($health['scheduler_health'],['FAILED','NEEDS_REVIEW'],true)?$health['scheduler_health']:'UNKNOWN';
   if(isset($signal['scheduler_health'])||$signal['stale_running']>0||$signal['terminal_unreconciled']>0||$signal['review_required']>0)
    $signal['requires_attention']=true;
   if(isset($health['disk'])){
    $states=[];foreach($health['disk']['filesystems']??[] as $sample)$states[]=in_array($sample['state']??null,['OK','LOW','UNKNOWN'],true)?$sample['state']:'UNKNOWN';
    $signal['disk_state']=(!$states||in_array('UNKNOWN',$states,true))?'UNKNOWN':(in_array('LOW',$states,true)?'LOW':'OK');
    $signal['requires_attention']=$signal['requires_attention']||$signal['disk_state']!=='OK';
   }
   $key=hash('sha256',json_encode($signal,JSON_THROW_ON_ERROR));$state=$real.'/last.sha256';$old=is_file($state)?trim((string)file_get_contents($state)):null;
   if($old===$key)return ['emitted'=>false,'requires_attention'=>$signal['requires_attention']||$signal['queue_backlog']];
   $log=$real.'/alerts.jsonl';clearstatcache(true,$log);
   if(is_file($log)&&filesize($log)>1048576&&!@rename($log,$real.'/alerts.previous.jsonl'))
    throw new \RuntimeException('ALERT_WRITE_FAILED');
   $event=['at'=>gmdate('Y-m-d\TH:i:s\Z'),'type'=>$signal['requires_attention']||$signal['queue_backlog']?'QUEUE_ATTENTION':'QUEUE_RECOVERED','signal'=>$signal];
   $line=json_encode($event,JSON_THROW_ON_ERROR)."\n";
   $temp=$real.'/last.tmp';
   $stream=@fopen($log,'ab');
   if(!$stream)throw new \RuntimeException('ALERT_WRITE_FAILED');
   try{
    $stat=fstat($stream);
    if(!$stat||!@chmod($log,0600)||@file_put_contents($temp,$key)!==strlen($key)||!@chmod($temp,0600))
     throw new \RuntimeException('ALERT_WRITE_FAILED');
    // The directory lock serializes writers. Do not acknowledge a partial
    // line, or publish a deduplication key before the complete event.
    if(@fwrite($stream,$line)!==strlen($line)||!@fflush($stream)||!@rename($temp,$state)){
     if(!@ftruncate($stream,$stat['size']))throw new \RuntimeException('ALERT_ROLLBACK_FAILED');
     throw new \RuntimeException('ALERT_WRITE_FAILED');
    }
   }finally{
    fclose($stream);
    if(is_file($temp))@unlink($temp);
   }
   return ['emitted'=>true,'requires_attention'=>$event['type']==='QUEUE_ATTENTION'];
  }finally{flock($lock,LOCK_UN);fclose($lock);}
 }
}
