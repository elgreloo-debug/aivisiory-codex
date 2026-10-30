<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/JobBillingPolicy.php';
/** Attaches an existing reservation to a queued job; never starts or settles money. */
final class OfflineJobBillingLink {
 public static function attach(\PDO $db,int $userId,int $projectId,string $jobId,int $operationId):array {
  JobBillingPolicy::bindingKey($userId,$projectId,$jobId);
  if($operationId<1)throw new \InvalidArgumentException('INVALID_OPERATION_ID');
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_BILLING_TRANSACTION');
  $db->beginTransaction();
  try{
   // Lock wallet first, then operation, then job to avoid conflicting lock order.
   $s=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE');$s->execute([$userId,'USD']);$wallet=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $s=$db->prepare('SELECT id,service_id,idempotency_key,quote_cents,quote_snapshot_json,state FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE');$s->execute([$operationId,$wallet['id']]);$operation=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$operation)throw new \DomainException('OPERATION_NOT_FOUND');
   $s=$db->prepare('SELECT user_id,project_id,job_id,service_id,status FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$s->execute([$userId,$projectId,$jobId]);$job=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$job)throw new \DomainException('JOB_NOT_FOUND');
   $s=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$s->execute([$userId,$projectId,$jobId]);$existing=$s->fetchColumn();
   if($existing!==false){
    if((int)$existing!==$operationId)throw new \DomainException('JOB_ALREADY_BOUND');
    $db->commit();return ['operation_id'=>$operationId,'replayed'=>true,'charged'=>false];
   }
   $operation['quote_cents']=JobBillingPolicy::parseDatabaseCents($operation['quote_cents']);
   $quote=json_decode((string)$operation['quote_snapshot_json'],true,512,JSON_THROW_ON_ERROR);
   if(!is_array($quote))throw new \DomainException('INVALID_QUOTE');
   JobBillingPolicy::assertBinding($job,$operation,$quote);
   $s=$db->prepare('INSERT INTO offline_job_billing_links(user_id,project_id,job_id,operation_id) VALUES(?,?,?,?)');
   $s->execute([$userId,$projectId,$jobId,$operationId]);
   if($s->rowCount()!==1)throw new \RuntimeException('BILLING_LINK_CONFLICT');
   $db->commit();return ['operation_id'=>$operationId,'replayed'=>false,'charged'=>false];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
