<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/JobSupervisor.php';
require_once __DIR__.'/../Finance/OfflineJobPostRun.php';
/** Bounded tenant-scoped offline queue drain. No external providers or retries; only existing billing links may be reconciled. */
final class OfflineJobBatchWorker {
 public static function validateLimit(int $limit):void {
  if($limit<1||$limit>50)throw new \InvalidArgumentException('INVALID_WORKER_LIMIT');
 }
 /** Discovery is read-only; claiming is exclusively handled by OfflineJobQueue. */
 public static function pending(\PDO $db,int $userId,int $projectId,int $limit=10):array {
  self::validateLimit($limit);
  if($userId<1||$projectId<1)throw new \InvalidArgumentException('INVALID_WORKER_SCOPE');
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_WORKER_TRANSACTION');
  $stmt=$db->prepare('SELECT job_id FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND status=? ORDER BY created_at ASC,id ASC LIMIT '.(int)$limit);
  $stmt->execute([$userId,$projectId,'VALIDATED']);
  $ids=[];
  while(($id=$stmt->fetchColumn())!==false){
   if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$id))throw new \DomainException('INVALID_QUEUED_JOB_ID');
   $ids[]=$id;
  }
  return $ids;
 }
 /** Processes each job at most once per invocation. A concurrent claim may fail safely. */
 public static function drain(\PDO $db,OfflineServiceGateway $gateway,int $userId,int $projectId,int $limit=10):array {
  $ids=self::pending($db,$userId,$projectId,$limit);
  $items=[];$succeeded=0;$failed=0;$skipped=0;
  foreach($ids as $id){
   try {
    $result=JobSupervisor::run($db,$userId,$projectId,$id);
    $status=$result['status']==='SUCCEEDED'?'SUCCEEDED':'FAILED';
    // Persisted result is committed before financial reconciliation. Fail closed on uncertainty.
    try {
     $billing=\AIVisiory\Finance\OfflineJobPostRun::afterRun($db,$userId,$projectId,$id,$status);
     if(($billing['decision']??null)==='RECONCILED' && ($billing['result']['decision']??null)==='MANUAL_REVIEW')$status='NEEDS_RECONCILIATION';
    }catch(\Throwable $billingError){$status='NEEDS_RECONCILIATION';}
   }catch(\Throwable $e){
    // No retries or internal exception details. Operator reconciliation required.
    $status=in_array($e->getMessage(),['PROJECT_ACTIVE_LIMIT','PROJECT_QUEUE_BUSY'],true)?'SKIPPED_PROJECT_LIMIT':(in_array($e->getMessage(),['JOB_NOT_CLAIMABLE','RESERVATION_NOT_READY'],true)?'SKIPPED_ALREADY_CLAIMED':'NEEDS_RECONCILIATION');
   }
   $items[]=['job_id'=>$id,'status'=>$status];
   if($status==='SUCCEEDED')$succeeded++;elseif(in_array($status,['SKIPPED_ALREADY_CLAIMED','SKIPPED_PROJECT_LIMIT'],true))$skipped++;else $failed++;
  }
  return ['execution_kind'=>'OFFLINE_BATCH_WORKER','billable'=>false,'scanned'=>count($ids),'succeeded'=>$succeeded,'skipped_concurrent'=>$skipped,'failed_or_unresolved'=>$failed,'jobs'=>$items];
 }
}
