<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/OfflineJobSettlement.php';
/** Trusted server-only financial recovery for persisted offline jobs. No provider retry. */
final class OfflineJobRecovery {
 /** Pure conservative decision: uncertain RUNNING jobs never release money. */
 public static function decide(string $jobStatus,string $operationState):string {
  if($operationState==='CHARGED')return 'ALREADY_CHARGED';
  if($operationState==='CANCELLED')return 'ALREADY_RELEASED';
  if($jobStatus==='SUCCEEDED'&&$operationState==='RUNNING')return 'VERIFY_AND_SETTLE';
  if(in_array($jobStatus,['FAILED','REJECTED'],true)&&in_array($operationState,['RESERVED','RUNNING'],true))return 'RELEASE_FAILED_JOB';
  return 'MANUAL_REVIEW';
 }
 /** Atomically release a reservation for a definitively failed job, including RUNNING operations.
  * Wallet -> operation -> job is the common lock order. Never dispatch or retry a job here.
  */
 public static function releaseFailed(\PDO $db,int $userId,int $projectId,string $jobId):array {
  JobBillingPolicy::bindingKey($userId,$projectId,$jobId);
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_RECOVERY_TRANSACTION');
  $db->beginTransaction();
  try {
   $s=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE');$s->execute([$userId,'USD']);$wid=(int)$s->fetchColumn();
   if($wid<1)throw new \DomainException('WALLET_NOT_FOUND');
   $s=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?');$s->execute([$userId,$projectId,$jobId]);$opId=(int)$s->fetchColumn();
   if($opId<1)throw new \DomainException('BILLING_LINK_NOT_FOUND');
   $s=$db->prepare('SELECT id,state,reserved_cents FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE');$s->execute([$opId,$wid]);$op=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$op)throw new \DomainException('OPERATION_NOT_FOUND');
   $s=$db->prepare('SELECT status FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$s->execute([$userId,$projectId,$jobId]);$job=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$job)throw new \DomainException('JOB_NOT_FOUND');
   if(!in_array($job['status'],['FAILED','REJECTED'],true))throw new \DomainException('JOB_NOT_TERMINALLY_FAILED');
   if($op['state']==='CANCELLED'){$db->commit();return ['operation_id'=>$opId,'state'=>'CANCELLED','replayed'=>true];}
   if(!in_array($op['state'],['RESERVED','RUNNING'],true))throw new \DomainException('OPERATION_NOT_RELEASABLE');
   $amount=(int)$op['reserved_cents'];if($amount<1)throw new \DomainException('INVALID_RESERVATION');
   $s=$db->prepare("UPDATE billable_operations SET state='CANCELLED',reserved_cents=0 WHERE id=? AND wallet_id=? AND state=? AND reserved_cents=?");$s->execute([$opId,$wid,$op['state'],$amount]);if($s->rowCount()!==1)throw new \RuntimeException('RELEASE_CONFLICT');
   $s=$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents+?,reserved_cents=reserved_cents-?,version=version+1 WHERE id=? AND reserved_cents>=?');$s->execute([$amount,$amount,$wid,$amount]);if($s->rowCount()!==1)throw new \RuntimeException('WALLET_CONFLICT');
   $s=$db->prepare('INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)');$s->execute([$wid,$opId,'failed-job-release:'.$opId,'RELEASE',$amount,-$amount]);
   $db->commit();return ['operation_id'=>$opId,'state'=>'CANCELLED','released_cents'=>$amount,'replayed'=>false];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 /** Post-execution reconciliation: only verified success can charge, definite failure can release. */
 public static function reconcile(\PDO $db,int $userId,int $projectId,string $jobId):array {
  JobBillingPolicy::bindingKey($userId,$projectId,$jobId);
  $s=$db->prepare('SELECT j.status,o.state FROM offline_analysis_jobs j JOIN offline_job_billing_links l ON l.user_id=j.user_id AND l.project_id=j.project_id AND l.job_id=j.job_id JOIN billable_operations o ON o.id=l.operation_id JOIN wallet_accounts w ON w.id=o.wallet_id AND w.user_id=j.user_id AND w.currency=? WHERE j.user_id=? AND j.project_id=? AND j.job_id=?');
  $s->execute(['USD',$userId,$projectId,$jobId]);$row=$s->fetch(\PDO::FETCH_ASSOC);
  if(!$row)throw new \DomainException('LINKED_JOB_NOT_FOUND');
  $decision=self::decide($row['status'],$row['state']);
  if($decision==='VERIFY_AND_SETTLE')return OfflineJobSettlement::settle($db,$userId,$projectId,$jobId);
  if($decision==='RELEASE_FAILED_JOB')return self::releaseFailed($db,$userId,$projectId,$jobId);
  return ['decision'=>$decision,'state'=>$row['state'],'replayed'=>true];
 }
}
