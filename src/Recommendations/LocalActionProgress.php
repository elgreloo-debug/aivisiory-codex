<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
require_once __DIR__.'/LocalActionView.php';
/** Pure progress overlay; caller must load/save records with tenant, project and URL ACL. */
final class LocalActionProgress {
 public const STATUSES=['OPEN','IN_PROGRESS','USER_MARKED_FIXED','VERIFIED_FIXED','STILL_PRESENT','NOT_APPLICABLE'];
 public static function fingerprint(array $task):string {
  foreach(['finding_code','action_code','priority'] as $field)if(!is_string($task[$field]??null)||$task[$field]==='')throw new \InvalidArgumentException('Invalid task');
  return hash('sha256',json_encode([$task['finding_code'],$task['action_code'],$task['priority'],$task['evidence']??null],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 public static function apply(array $view,array $saved):array {
  if(($view['schema']??null)!=='local_action_view_v1'||!is_array($view['tasks']??null))throw new \InvalidArgumentException('Invalid view');
  $seen=[];$stale=[];$statuses=array_fill_keys(self::STATUSES,0);
  foreach($view['tasks'] as &$task){
   $id=hash('sha256',$task['finding_code']."\0".$task['action_code']);
   if(isset($seen[$id]))throw new \InvalidArgumentException('Duplicate task');
   $seen[$id]=true;$fingerprint=self::fingerprint($task);
   $task['id']=$id;$task['fingerprint']=$fingerprint;
   $record=$saved[$id]??null;
   if($record!==null){
    if(!is_array($record)||!in_array($record['status']??null,self::STATUSES,true)||!is_string($record['fingerprint']??null))throw new \InvalidArgumentException('Invalid saved status');
    if(!hash_equals($fingerprint,$record['fingerprint']))$stale[]=$id;
    else $task['status']=$record['status'];
   }
   $statuses[$task['status']]++;
  }
  unset($task);
  $view['statuses']=$statuses;$view['stale_progress']=$stale;
  $pending=array_values(array_filter($view['tasks'],static fn(array $t):bool=>!in_array($t['status'],['VERIFIED_FIXED','NOT_APPLICABLE'],true)));
  $view['pending']=count($pending);$view['next_action']=$pending[0]??null;
  $view['status']='PROGRESS_OVERLAY_NOT_PERSISTED';
  return $view;
 }
 public static function update(array $view,array $saved,string $id,string $status):array {
  if(!in_array($status,self::STATUSES,true))throw new \InvalidArgumentException('Invalid status');
  $view=self::apply($view,[]);
  foreach($view['tasks'] as $task){if(hash_equals($task['id'],$id)){
   if($status==='VERIFIED_FIXED')throw new \InvalidArgumentException('Verified fixed requires independent recheck');
   $saved[$id]=['status'=>$status,'fingerprint'=>$task['fingerprint']];return $saved;
  }}
  throw new \InvalidArgumentException('Unknown task');
 }
}
