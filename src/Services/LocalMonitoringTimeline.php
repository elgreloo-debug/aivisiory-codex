<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/LocalMonitoringEvaluator.php';
/** Deterministic evaluation of user-supplied chronological metric snapshots. No polling or delivery. */
final class LocalMonitoringTimeline {
 public static function evaluate(array $rules,array $snapshots):array {
  if(!array_is_list($snapshots)||count($snapshots)<2||count($snapshots)>365)throw new \InvalidArgumentException('INVALID_TIMELINE_LENGTH');
  $last=null;$previous=[];$events=[];$series=[];$counts=['NEWLY_TRIGGERED'=>0,'RESOLVED'=>0,'UNKNOWN'=>0,'UNCHANGED'=>0];
  foreach($snapshots as $i=>$snapshot){
   if(!is_array($snapshot)||!is_string($snapshot['at']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$snapshot['at'])||!is_array($snapshot['metrics']??null))throw new \InvalidArgumentException('INVALID_TIMELINE_SNAPSHOT');
   $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$snapshot['at'],new \DateTimeZone('UTC'));
   if($date===false||$date->format('Y-m-d\TH:i:s\Z')!==$snapshot['at'])throw new \InvalidArgumentException('INVALID_TIMELINE_DATE');
   $timestamp=$date->getTimestamp();
   if($last!==null&&$timestamp<=$last)throw new \InvalidArgumentException('TIMELINE_NOT_INCREASING');
   $last=$timestamp;
   $current=$snapshot['metrics'];
   $result=LocalMonitoringEvaluator::evaluate($rules,$current,$previous);
   $series[]=['at'=>$snapshot['at'],'triggered_count'=>$result['result']['triggered_count'],'missing_count'=>$result['result']['missing_count']];
   if($i>0){
    foreach($result['result']['rules'] as $rule){
     $transition=$rule['transition'];$counts[$transition]++;
     if($transition==='NEWLY_TRIGGERED'||$transition==='RESOLVED')$events[]=['at'=>$snapshot['at'],'rule_id'=>$rule['id'],'metric'=>$rule['metric'],'transition'=>$transition,'value'=>$rule['current'],'threshold'=>$rule['threshold']];
    }
   }
   $previous=$current;
  }
  return ['service'=>'monitoring','source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_ANALYSIS_NOT_LIVE','execution_kind'=>'LOCAL_TIMELINE_EVALUATION','observed_at'=>null,'billable'=>false,'limits'=>['No automatic collection, scheduling, persistence, or notifications.'],'result'=>['snapshots_count'=>count($series),'series'=>$series,'events'=>$events,'transition_counts'=>$counts]];
 }
}
