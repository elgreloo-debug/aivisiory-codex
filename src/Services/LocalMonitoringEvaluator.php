<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/LocalOperationalProcessors.php';
/** Evaluate explicit user-supplied metric snapshots; no polling, persistence or alerts delivery. */
final class LocalMonitoringEvaluator {
 public static function evaluate(array $rules,array $current,array $previous=[]):array {
  $prepared=LocalOperationalProcessors::run('monitoring',['rules'=>$rules]);
  foreach (['current'=>$current,'previous'=>$previous] as $label=>$snapshot) {
   if (!is_array($snapshot)||($snapshot!==[]&&array_is_list($snapshot)))throw new \InvalidArgumentException('INVALID_SNAPSHOT:'.$label);
   foreach($snapshot as $metric=>$value) {
    if(!in_array($metric,['clicks','impressions','sessions','conversions'],true)||!is_int($value)&&!is_float($value)||!is_finite((float)$value)||$value<0)throw new \InvalidArgumentException('INVALID_METRIC:'.$metric);
   }
  }
  $results=[];$triggered=0;$unknown=0;$newlyTriggered=0;$resolved=0;
  foreach($prepared['result']['validated_rules'] as $rule){
   $metric=$rule['metric'];$value=$current[$metric]??null;
   if($value===null){$state='NO_DATA';$unknown++;}
   else{$match=$rule['operator']==='lt'?$value<$rule['threshold']:$value>$rule['threshold'];$state=$match?'TRIGGERED':'NOT_TRIGGERED';if($match)$triggered++;}
   $prior=$previous[$metric]??null;
   $priorTriggered=$prior===null?null:($rule['operator']==='lt'?$prior<$rule['threshold']:$prior>$rule['threshold']);
   $transition=$value===null||$priorTriggered===null?'UNKNOWN':($state==='TRIGGERED'&&$priorTriggered===false?'NEWLY_TRIGGERED':($state==='NOT_TRIGGERED'&&$priorTriggered===true?'RESOLVED':'UNCHANGED'));
   if($transition==='NEWLY_TRIGGERED')$newlyTriggered++;
   if($transition==='RESOLVED')$resolved++;
   $results[]=['id'=>$rule['id'],'metric'=>$metric,'operator'=>$rule['operator'],'threshold'=>$rule['threshold'],'current'=>$value,'previous'=>$prior,'state'=>$state,'transition'=>$transition];
  }
  return ['service'=>'monitoring','source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_ANALYSIS_NOT_LIVE','observed_at'=>null,'execution_kind'=>'LOCAL_SNAPSHOT_EVALUATION','billable'=>false,'limits'=>['No polling, scheduling, notifications, provider verification or database persistence.'],'result'=>['rules'=>$results,'evaluated_count'=>count($results)-$unknown,'triggered_count'=>$triggered,'missing_count'=>$unknown,'newly_triggered_count'=>$newlyTriggered,'resolved_count'=>$resolved]];
 }
}
