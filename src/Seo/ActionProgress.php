<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Validated action-plan progress overlay. Persistence adapter must enforce tenant/project ownership. */
final class ActionProgress {
 public const STATUSES=['NOT_STARTED','IN_PROGRESS','DONE','DISMISSED'];
 public static function fingerprint(array $step):string {
  foreach(['finding_id','priority','action','evidence','verification'] as $field){if(!is_string($step[$field]??null))throw new \InvalidArgumentException('Invalid plan step');}
  return hash('sha256',json_encode(array_intersect_key($step,array_flip(['finding_id','priority','action','evidence','verification'])),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
 }
 public static function apply(array $report,array $saved):array {
  if(!is_array($report['action_plan']??null))throw new \InvalidArgumentException('Missing action plan');
  $seen=[];$done=0;$dismissed=0;$inProgress=0;$stale=[];
  foreach($report['action_plan'] as &$step){
   if(!is_array($step))throw new \InvalidArgumentException('Invalid plan step');
   $id=$step['finding_id']??null;
   if(!is_string($id)||$id===''||isset($seen[$id]))throw new \InvalidArgumentException('Duplicate or invalid finding');
   $seen[$id]=true;$fingerprint=self::fingerprint($step);
   // A report must not carry forward user progress or timestamps without a matching saved fingerprint.
   $step['status']='NOT_STARTED';unset($step['status_updated_at']);
   $state=$saved[$id]??null;
   if($state!==null){
    if(!is_array($state)||!in_array($state['status']??null,self::STATUSES,true)||!is_string($state['fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$state['fingerprint']))throw new \InvalidArgumentException('Invalid saved progress');
    if(!hash_equals($fingerprint,$state['fingerprint'])){$stale[]=$id;}
    else{$step['status']=$state['status'];if(isset($state['updated_at'])&&is_string($state['updated_at'])&&preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$state['updated_at']))$step['status_updated_at']=$state['updated_at'];}
   }
   $step['fingerprint']=$fingerprint;
   if($step['status']==='DONE')$done++;
   if($step['status']==='DISMISSED')$dismissed++;
   if($step['status']==='IN_PROGRESS')$inProgress++;
  }
  unset($step);
  $total=count($report['action_plan']);
  $report['completion']=['total'=>$total,'completed'=>$done,'dismissed'=>$dismissed,'in_progress'=>$inProgress,'remaining'=>$total-$done-$dismissed,'stale_progress'=>$stale];
  return $report;
 }
 public static function update(array $report,array $saved,string $findingId,string $status):array {
  if(!in_array($status,self::STATUSES,true))throw new \InvalidArgumentException('Invalid status');
  $found=null;
  foreach($report['action_plan']??[] as $step){if(($step['finding_id']??null)===$findingId){$found=$step;break;}}
  if($found===null)throw new \InvalidArgumentException('Unknown finding');
  $saved[$findingId]=['status'=>$status,'fingerprint'=>self::fingerprint($found)];
  return $saved;
 }
}
