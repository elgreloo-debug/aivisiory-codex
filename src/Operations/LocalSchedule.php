<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/BackupAlert.php';
/** Trusted CLI scheduler: fixed task names, durable state and one nonblocking execution lock. */
final class LocalSchedule {
 public static function tick(string $stateFile,array $tasks,callable $execute,int $now,?callable $observe=null):array {
  if($now<0)throw new \InvalidArgumentException('INVALID_SCHEDULE');$normalized=self::validateTasks($tasks);
  $parent=realpath(dirname($stateFile));$public=realpath(__DIR__.'/../../public');if(!$parent||$parent===$public||str_starts_with($parent,$public.DIRECTORY_SEPARATOR)||is_link($stateFile)||is_link($stateFile.'.lock'))throw new \InvalidArgumentException('PRIVATE_SCHEDULE_PATH_REQUIRED');
  $lock=fopen($stateFile.'.lock','c');if(!$lock)throw new \RuntimeException('SCHEDULE_LOCK_UNAVAILABLE');chmod($stateFile.'.lock',0600);if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);return ['state'=>'BUSY','runs'=>[]];}
  try{
   $state=is_file($stateFile)?json_decode((string)file_get_contents($stateFile),true,32,JSON_THROW_ON_ERROR):['version'=>1,'tasks'=>[]];if(($state['version']??null)!==1||!is_array($state['tasks']??null))throw new \RuntimeException('INVALID_SCHEDULE_STATE');$runs=[];
   foreach($normalized as $id=>$task){if(!$task['enabled'])continue;$previous=$state['tasks'][$id]??[];
    if(in_array($previous['state']??null,['RUNNING','NEEDS_REVIEW'],true)){$state['tasks'][$id]['state']='NEEDS_REVIEW';if($observe&&in_array($id,['backup','health'],true)){try{$state['tasks'][$id]['notification']=$observe($id,['state'=>'NEEDS_REVIEW','error'=>($id==='backup'?'BACKUP_NEEDS_REVIEW':'HEALTH_NEEDS_REVIEW')]);}catch(\Throwable $e){$state['tasks'][$id]['notification']=['emitted'=>false,'error'=>'LOCAL_ALERT_WRITE_FAILED'];}}$runs[]=['task'=>$id,'state'=>'NEEDS_REVIEW'];continue;}
    if(isset($previous['next_at'])&&!is_int($previous['next_at']))throw new \RuntimeException('INVALID_SCHEDULE_STATE');if(($previous['next_at']??0)>$now)continue;
    $state['tasks'][$id]=['state'=>'RUNNING','started_at'=>$now];
    if($id==='backup' && self::verifiedAt($previous)!==null){
     $state['tasks'][$id]['last_verified_at']=$previous['completed_at'];
    }
    self::save($stateFile,$state);
    try{$result=$execute($id);$entry=['state'=>'SUCCEEDED','completed_at'=>$now,'next_at'=>$now+$task['interval_seconds'],'result'=>$result];}
    catch(\Throwable $e){$code=$id==='backup'?BackupAlert::safeCode($e->getMessage()):(preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'TASK_FAILED');$entry=['state'=>'FAILED','completed_at'=>$now,'next_at'=>$now+max(60,min(3600,$task['interval_seconds'])),'error'=>$code];}
    if($observe){try{$entry['notification']=$observe($id,$entry);}catch(\Throwable $e){$entry['notification']=['emitted'=>false,'error'=>'LOCAL_ALERT_WRITE_FAILED'];$entry['result']['requires_attention']=true;}}
    $state['tasks'][$id]=$entry;self::save($stateFile,$state);$runs[]=['task'=>$id,'state'=>$entry['state'],'requires_attention'=>($entry['result']['requires_attention']??false)===true];
   }
   self::save($stateFile,$state);return ['state'=>count(array_filter($runs,fn($x)=>$x['state']!=='SUCCEEDED'||!empty($x['requires_attention'])))?'ATTENTION':'OK','runs'=>$runs];
  }finally{flock($lock,LOCK_UN);fclose($lock);}
 }
 /** A successful task without an authenticated snapshot is not a recovery point. */
 public static function verifiedAt(array $entry):?int {
  if(($entry['state']??null)!=='SUCCEEDED'||($entry['result']['verified']??null)!==true
    ||!empty($entry['result']['requires_attention'])||!empty($entry['notification']['error']))return null;
  $at=$entry['completed_at']??null;
  return is_int($at)&&$at>=0?$at:null;
 }
 public static function validateTasks(array $tasks):array {
  if(!array_is_list($tasks)||count($tasks)>8)throw new \InvalidArgumentException('INVALID_SCHEDULE');$normalized=[];
  foreach($tasks as $task){if(!is_array($task)||array_is_list($task)||array_diff(array_keys($task),['id','interval_seconds','enabled']))throw new \InvalidArgumentException('INVALID_SCHEDULE_TASK');$id=$task['id']??null;$interval=$task['interval_seconds']??null;if(!in_array($id,['health','backup','import_retention'],true)||isset($normalized[$id])||!is_int($interval)||$interval<60||$interval>2592000||!is_bool($task['enabled']??null))throw new \InvalidArgumentException('INVALID_SCHEDULE_TASK');$normalized[$id]=$task;}
  return $normalized;
 }
 private static function save(string $path,array $state):void {
  $temporary=tempnam(dirname($path),'.schedule-');if($temporary===false)throw new \RuntimeException('SCHEDULE_STATE_UNAVAILABLE');chmod($temporary,0600);
  try{if(file_put_contents($temporary,json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))===false||!rename($temporary,$path))throw new \RuntimeException('SCHEDULE_STATE_WRITE_FAILED');}finally{if(is_file($temporary))unlink($temporary);}
 }
}
