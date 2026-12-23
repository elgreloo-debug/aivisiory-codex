<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/QuoteConfirmation.php';
require_once __DIR__.'/JobBillingPolicy.php';
require_once __DIR__.'/CanonicalJson.php';
require_once __DIR__.'/SpendingLimit.php';
/** Atomically reserve a fixed, server-priced quote and bind it to a tenant-scoped job. */
final class ConfirmedJobReservation {
 public static function execute(\PDO $db,int $userId,int $projectId,string $jobId,array $serverQuote,string $confirmationToken,int $now,string $secret,?int $tenantId=null):array {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_CONFIRMATION_TRANSACTION');
  QuoteConfirmation::verify($confirmationToken,$userId,$projectId,$jobId,$serverQuote,$now,$secret);
  // The caller MUST load this quote from authoritative server pricing storage, never request JSON.
  $serviceId=$serverQuote['service_id'];$amount=$serverQuote['client_price_cents'];
  if($amount>100000000)throw new \DomainException('QUOTE_TOO_LARGE');
  $json=json_encode($serverQuote,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  if(strlen($json)>65535)throw new \DomainException('QUOTE_TOO_LARGE');
  $key=JobBillingPolicy::bindingKey($userId,$projectId,$jobId);
  $db->beginTransaction();
  try {
   if($tenantId!==null)\AIVisiory\Security\Security::lockProjectAccess($db,$tenantId,$userId,$projectId,activeOnly:true);
   $s=$db->prepare('SELECT id,available_cents,reserved_cents,monthly_limit_cents FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE');$s->execute([$userId,'USD']);$wallet=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');$wid=JobBillingPolicy::parseDatabaseCents($wallet['id']);
   $available=JobBillingPolicy::parseDatabaseNonnegativeCents($wallet['available_cents']);
   $s=$db->prepare('SELECT id,service_id,idempotency_key,quote_cents,quote_snapshot_json,state,charged_cents FROM billable_operations WHERE wallet_id=? AND idempotency_key=? FOR UPDATE');$s->execute([$wid,$key]);$op=$s->fetch(\PDO::FETCH_ASSOC)?:null;
   $s=$db->prepare('SELECT user_id,project_id,job_id,service_id,status FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$s->execute([$userId,$projectId,$jobId]);$job=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$job)throw new \DomainException('JOB_NOT_FOUND');
   $job['user_id']=JobBillingPolicy::parseDatabaseCents($job['user_id']);
   $job['project_id']=JobBillingPolicy::parseDatabaseCents($job['project_id']);
   if($job['user_id']!==$userId||$job['project_id']!==$projectId)throw new \DomainException('JOB_SCOPE_MISMATCH');
   $s=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$s->execute([$userId,$projectId,$jobId]);$linked=$s->fetchColumn();
   if($op){
    $op['quote_cents']=JobBillingPolicy::parseDatabaseCents($op['quote_cents']);
    if($op['service_id']!==$serviceId||$op['quote_cents']!==$amount||!CanonicalJson::storedValueMatches((string)$op['quote_snapshot_json'],$serverQuote))throw new \DomainException('IDEMPOTENCY_CONFLICT');
    if($linked!==false&&(int)$linked===(int)$op['id']&&in_array($op['state'],['RESERVED','RUNNING','CHARGED','CANCELLED','REVIEW_REQUIRED'],true)){
     // Existing exact binding may be replayed after dispatch; it never reserves again.
     $boundJob=$job;$boundJob['status']='VALIDATED';$boundOp=$op;$boundOp['state']='RESERVED';
     JobBillingPolicy::assertBinding($boundJob,$boundOp,$serverQuote);
     $db->commit();return ['operation_id'=>(int)$op['id'],'state'=>$op['state'],'replayed'=>true,'charged_cents'=>(int)$op['charged_cents']];
    }
    JobBillingPolicy::assertBinding($job,$op,$serverQuote);
    if($linked!==false&&(int)$linked!==(int)$op['id'])throw new \DomainException('JOB_ALREADY_BOUND');
    if($linked===false){$s=$db->prepare('INSERT INTO offline_job_billing_links(user_id,project_id,job_id,operation_id) VALUES(?,?,?,?)');$s->execute([$userId,$projectId,$jobId,$op['id']]);}
    $db->commit();return ['operation_id'=>(int)$op['id'],'state'=>$op['state'],'replayed'=>true,'charged_cents'=>0];
   }
   if($linked!==false)throw new \DomainException('JOB_ALREADY_BOUND');
   JobBillingPolicy::assertBinding($job,['state'=>'RESERVED','service_id'=>$serviceId,'idempotency_key'=>$key,'quote_cents'=>$amount],$serverQuote);
   if($available<$amount)throw new \DomainException('INSUFFICIENT_FUNDS');
   SpendingLimit::check($db,$wallet,$amount);
   $s=$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents-?,reserved_cents=reserved_cents+?,version=version+1 WHERE id=? AND available_cents>=?');$s->execute([$amount,$amount,$wid,$amount]);if($s->rowCount()!==1)throw new \RuntimeException('WALLET_WRITE_CONFLICT');
   $s=$db->prepare("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,reserved_cents,state) VALUES(?,?,?,?,?,?,'RESERVED')");$s->execute([$wid,$serviceId,$key,$json,$amount,$amount]);$operationId=(int)$db->lastInsertId();
   $s=$db->prepare('INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)');$s->execute([$wid,$operationId,'reserve:'.$operationId,'RESERVE',-$amount,$amount]);
   $s=$db->prepare('INSERT INTO offline_job_billing_links(user_id,project_id,job_id,operation_id) VALUES(?,?,?,?)');$s->execute([$userId,$projectId,$jobId,$operationId]);
   $db->commit();return ['operation_id'=>$operationId,'state'=>'RESERVED','replayed'=>false,'charged_cents'=>0];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
