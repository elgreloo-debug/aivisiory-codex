<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/JobBillingPolicy.php';
require_once __DIR__.'/../Services/OfflineJobQueue.php';
use AIVisiory\Services\OfflineJobLifecycle;
use AIVisiory\Services\OfflineJobQueue;
/** Atomic start of a billing-linked offline job. Lock order for reports: membership, report, wallet, operation, job. */
final class OfflineJobStart {
 public static function claim(\PDO $db,int $userId,int $projectId,string $jobId):array {
  JobBillingPolicy::bindingKey($userId,$projectId,$jobId);
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_START_TRANSACTION');
  $gate=\AIVisiory\Services\ProjectQueueLimits::begin($db,'offline',$projectId);
  try {
   \AIVisiory\Services\ReportJobAccess::lock($db,$userId,$projectId,$jobId);
   $s=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE');
   $s->execute([$userId,'USD']);$walletId=(int)$s->fetchColumn();
   if($walletId<1)throw new \DomainException('WALLET_NOT_FOUND');
   $s=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?');
   $s->execute([$userId,$projectId,$jobId]);$operationId=(int)$s->fetchColumn();
   if($operationId<1)throw new \DomainException('BILLING_LINK_NOT_FOUND');
   $s=$db->prepare('SELECT id,service_id,idempotency_key,quote_cents,reserved_cents,state FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE');
   $s->execute([$operationId,$walletId]);$op=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$op||$op['state']!=='RESERVED'||(int)$op['reserved_cents']<1||(int)$op['reserved_cents']!==(int)$op['quote_cents'])throw new \DomainException('RESERVATION_NOT_READY');
   if($op['idempotency_key']!==JobBillingPolicy::bindingKey($userId,$projectId,$jobId))throw new \DomainException('BINDING_KEY_MISMATCH');
   $s=$db->prepare('SELECT service_id,revision,snapshot_json FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');
   $s->execute([$userId,$projectId,$jobId]);$job=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$job||$job['service_id']!==$op['service_id'])throw new \DomainException('JOB_SERVICE_MISMATCH');
   $record=OfflineJobLifecycle::decodeSnapshot((string)$job['snapshot_json']);
   if($record['status']!=='VALIDATED'||$record['revision']!==1||(int)$job['revision']!==1)throw new \DomainException('JOB_NOT_CLAIMABLE');
   \AIVisiory\Services\ProjectQueueLimits::capacity($db,'offline',$projectId,true);$input=OfflineJobQueue::readInput($db,$userId,$projectId,$jobId);
   $next=OfflineJobLifecycle::advance($record,'RUNNING');
   $s=$db->prepare("UPDATE billable_operations SET state='RUNNING' WHERE id=? AND wallet_id=? AND state='RESERVED'");
   $s->execute([$operationId,$walletId]);if($s->rowCount()!==1)throw new \RuntimeException('START_OPERATION_CONFLICT');
   $s=$db->prepare('UPDATE offline_analysis_jobs SET status=?,revision=?,snapshot_json=? WHERE user_id=? AND project_id=? AND job_id=? AND revision=1');
   $s->execute(['RUNNING',2,OfflineJobLifecycle::encodeSnapshot($next),$userId,$projectId,$jobId]);
   if($s->rowCount()!==1)throw new \RuntimeException('START_JOB_CONFLICT');
   $db->commit();return ['record'=>$next,'input'=>$input,'operation_id'=>$operationId];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{\AIVisiory\Services\ProjectQueueLimits::release($db,$gate);}
 }
}
