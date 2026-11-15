<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
/** Read-only readiness. A successful queue probe cannot hide a failed enabled task. */
final class ScheduleHealth {
 public static function ready(array $state,array $tasks,int $now):bool {
  $health=$state['tasks']['health']??[];$completed=$health['completed_at']??null;
  if($now<0||($state['version']??null)!==1||!($tasks['health']['enabled']??false)||($health['state']??null)!=='SUCCEEDED'||!is_int($completed)||$completed>$now+5||$now-$completed>=180||!empty($health['result']['requires_attention']))return false;
  foreach($tasks as $id=>$task){
   if(!$task['enabled'])continue;$entry=$state['tasks'][$id]??null;
   if(!is_array($entry)||!in_array($entry['state']??null,['SUCCEEDED','RUNNING'],true)||!empty($entry['result']['requires_attention'])||!empty($entry['notification']['error']))return false;
   $timestamp=$entry[$entry['state']==='RUNNING'?'started_at':'completed_at']??null;
   if(!is_int($timestamp)||$timestamp>$now+5)return false;
   if($id==='health')continue;
   $interval=$task['interval_seconds'];$grace=max(60,min(3600,(int)ceil($interval/4)));
   if($now-$timestamp>$interval+$grace)return false;
  }
  return true;
 }
}
