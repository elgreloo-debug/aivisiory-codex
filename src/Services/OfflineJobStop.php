<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/MySqlOfflineJobRepository.php';
require_once __DIR__.'/ReportJobAccess.php';

/** Stop intent shares the result writer's membership and job locks. No wallet access. */
final class OfflineJobStop {
 public static function arm(\PDO $db,int $user,int $project,string $job,int $seconds=60):void {
  self::change($db,$user,$project,$job,'AVAILABLE',false,$seconds);
 }

 public static function request(\PDO $db,int $user,int $project,string $job):void {
  self::change($db,$user,$project,$job,'REQUESTED');
 }

 /** Supervisor only, after confirmed process group exit. */
 public static function finish(\PDO $db,int $user,int $project,string $job,bool $timeout):array {
  return self::change($db,$user,$project,$job,'FINISH',$timeout);
 }

 private static function change(\PDO $db,int $user,int $project,string $job,string $action,bool $timeout=false,int $seconds=0):array {
  if($db->inTransaction())throw new \LogicException('NESTED_STOP_TRANSACTION');
  $db->beginTransaction();
  try{
   ReportJobAccess::lock($db,$user,$project,$job);
   $scope=[$user,$project,$job];
   $q=$db->prepare('SELECT snapshot_json,revision,status,service_id FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');
   $q->execute($scope);
   $row=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$row)throw new \DomainException('JOB_NOT_FOUND');
   // Use the locked row, not an earlier repeatable-read snapshot from the ACL lookup.
   $record=OfflineJobLifecycle::decodeSnapshot($row['snapshot_json']);
   if($record['revision']!==(int)$row['revision']||$record['status']!==$row['status']||$record['service']!==$row['service_id']||$record['job_id']!==$job)
    throw new \DomainException('JOB_STORAGE_INTEGRITY_ERROR');
   if($record['status']!=='RUNNING'){
    if($action!=='FINISH')throw new \DomainException('JOB_NOT_RUNNING');
    $db->commit();
    return $record;
   }
   $state=$record['stop_state']??null;
   if($action==='FINISH'){
    $reason=$state==='REQUESTED'?'USER_STOPPED':($timeout?'EXECUTION_TIMEOUT':'WORKER_EXITED_WITHOUT_RESULT');
    unset($record['stop_state'],$record['stop_until']);
    $record=OfflineJobLifecycle::advanceIfRevision($record,2,'FAILED',$reason);
    if($state==='REQUESTED')$record['stop_state']='CONFIRMED';
   }else{
    if($action==='AVAILABLE' ? $state!==null : !in_array($state,['AVAILABLE','REQUESTED'],true))
     throw new \DomainException('JOB_STOP_UNAVAILABLE');
    if($action==='AVAILABLE')$record['stop_until']=time()+$seconds;
    elseif($state==='AVAILABLE' && ($record['stop_until']??0)<=time())throw new \DomainException('JOB_STOP_EXPIRED');
    $record['stop_state']=$action;
   }
   $q=$db->prepare('UPDATE offline_analysis_jobs SET snapshot_json=?,status=?,revision=? WHERE user_id=? AND project_id=? AND job_id=?');
   $q->execute([OfflineJobLifecycle::encodeSnapshot($record),$record['status'],$record['revision'],...$scope]);
   $db->commit();
   return $record;
  }catch(\Throwable $e){
   if($db->inTransaction())$db->rollBack();
   throw $e;
  }
 }
}
