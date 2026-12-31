<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/VerifiedJobEvidence.php';
require_once __DIR__.'/JobBillingPolicy.php';
require_once __DIR__.'/WalletWorkflow.php';
/** Fixed-price settlement of a verified, completed offline job. No external billing. */
final class OfflineJobSettlement {
 public static function eligible(array $result,string $service,int $project):bool {
  return ($result['service']??null)===$service&&($result['project_id']??null)===$project
   &&($result['status']??null)==='COMPLETE'&&($result['billing_status']??null)==='BILLABLE'
   &&($result['billing_eligible']??null)===true&&($result['fixture_only']??false)===false
   &&($result['result_metadata']['verified_for_production']??null)===true
   &&($result['result_metadata']['billing_eligible']??null)===true;
 }
 public static function fixedPriceDecision(array $quote,int $reserved):int {
  if(($quote['currency']??null)!=='USD'||($quote['price_status']??null)!=='ESTIMATE_VERIFIED_INPUTS'||($quote['billing_model']??null)!=='FIXED_PRICE'||($quote['client_price_cents']??null)!==$reserved||$reserved<1)throw new \DomainException('FIXED_PRICE_NOT_VERIFIED');
  return $reserved;
 }
 public static function settle(\PDO $db,int $userId,int $projectId,string $jobId):array {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($userId<1||$projectId<1||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new \InvalidArgumentException('INVALID_JOB_SCOPE');
  if($db->inTransaction())throw new \DomainException('NESTED_BILLING_TRANSACTION');
  $db->beginTransaction();
  try {
   // Global lock order: wallet -> operation -> job -> result. Lock wallet before resolving the operation.
   $s=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE');$s->execute([$userId,'USD']);$wallet=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');$wid=(int)$wallet['id'];
   $s=$db->prepare('SELECT l.operation_id FROM offline_job_billing_links l WHERE l.user_id=? AND l.project_id=? AND l.job_id=?');$s->execute([$userId,$projectId,$jobId]);$operationId=(int)$s->fetchColumn();
   if($operationId<1)throw new \DomainException('BILLING_LINK_NOT_FOUND');
   $s=$db->prepare('SELECT id,service_id,idempotency_key,quote_snapshot_json,quote_cents,reserved_cents,charged_cents,state FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE');$s->execute([$operationId,$wid]);$op=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$op)throw new \DomainException('OPERATION_NOT_FOUND');
   $s=$db->prepare('SELECT user_id,project_id,job_id,service_id,status,revision,snapshot_json FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$s->execute([$userId,$projectId,$jobId]);$job=$s->fetch(\PDO::FETCH_ASSOC);
   if(!$job||$job['status']!=='SUCCEEDED')throw new \DomainException('JOB_NOT_SUCCESSFUL');
   if($op['service_id']!==$job['service_id']||$op['idempotency_key']!==JobBillingPolicy::bindingKey($userId,$projectId,$jobId))throw new \DomainException('BILLING_SCOPE_MISMATCH');
   $quote=json_decode((string)$op['quote_snapshot_json'],true,64,JSON_THROW_ON_ERROR);
   if(!is_array($quote)||($quote['service_id']??null)!==$job['service_id'])throw new \DomainException('QUOTE_MISMATCH');
   $charge=self::fixedPriceDecision($quote,(int)$op['quote_cents']);
   if($op['state']==='CHARGED'){
    if((int)$op['charged_cents']!==$charge)throw new \DomainException('SETTLEMENT_REPLAY_CONFLICT');
    $db->commit();return ['operation_id'=>$operationId,'state'=>'CHARGED','charged_cents'=>$charge,'replayed'=>true];
   }
   if($op['state']!=='RUNNING')throw new \DomainException('OPERATION_NOT_RUNNING');
   $snapshot=json_decode((string)$job['snapshot_json'],true,64,JSON_THROW_ON_ERROR);
   if(!is_array($snapshot)||($snapshot['revision']??null)!==(int)$job['revision']||($snapshot['status']??null)!=='SUCCEEDED'||($snapshot['service']??null)!==$job['service_id'])throw new \DomainException('JOB_SNAPSHOT_MISMATCH');
   $s=$db->prepare('SELECT result_json FROM offline_analysis_job_results WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$s->execute([$userId,$projectId,$jobId]);$json=$s->fetchColumn();
   if(!is_string($json)||strlen($json)>1048576)throw new \DomainException('RESULT_NOT_VERIFIED');
   $result=json_decode($json,true,64,JSON_THROW_ON_ERROR);
   if(!is_array($result))throw new \DomainException('RESULT_INVALID');
   $evidence=VerifiedJobEvidence::digest($job,$result);
   $reserved=(int)$op['reserved_cents'];if($reserved<$charge||$reserved>(int)$op['quote_cents'])throw new \DomainException('RESERVATION_MISMATCH');
   // A technically successful worker may still have produced a partial report.
   // Test funds are only available on the isolated, opt-in demo database.
   $demo=false;
   if(($quote['mock']??false)===true){
    require_once __DIR__.'/MockWorkflow.php';
    $demo=MockWorkflow::enabled($db);
   }
   if(!$demo&&(!self::eligible($result,$job['service_id'],$projectId)||isset($quote['mock']))){
    $s=$db->prepare("UPDATE billable_operations SET state='CANCELLED',reserved_cents=0 WHERE id=? AND wallet_id=? AND state='RUNNING' AND reserved_cents=?");
    $s->execute([$operationId,$wid,$reserved]);
    if($s->rowCount()!==1)throw new \RuntimeException('RELEASE_CONFLICT');
    $s=$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents+?,reserved_cents=reserved_cents-?,version=version+1 WHERE id=? AND reserved_cents>=?');
    $s->execute([$reserved,$reserved,$wid,$reserved]);
    if($s->rowCount()!==1)throw new \RuntimeException('WALLET_CONFLICT');
    $s=$db->prepare("INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,'RELEASE',?,?)");
    $s->execute([$wid,$operationId,'ineligible-job-release:'.$operationId,$reserved,-$reserved]);
    $db->commit();
    return ['operation_id'=>$operationId,'state'=>'CANCELLED','charged_cents'=>0,'released_cents'=>$reserved,'replayed'=>false];
   }
   $release=$reserved-$charge;
   $s=$db->prepare("UPDATE billable_operations SET state='CHARGED',reserved_cents=0,charged_cents=? WHERE id=? AND wallet_id=? AND state='RUNNING'");$s->execute([$charge,$operationId,$wid]);if($s->rowCount()!==1)throw new \RuntimeException('SETTLEMENT_CONFLICT');
   $s=$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents+?,reserved_cents=reserved_cents-?,version=version+1 WHERE id=? AND reserved_cents>=?');$s->execute([$release,$reserved,$wid,$reserved]);if($s->rowCount()!==1)throw new \RuntimeException('WALLET_CONFLICT');
   $s=$db->prepare('INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)');$s->execute([$wid,$operationId,'settle:'.$operationId,'CHARGE_AND_RELEASE',$release,-$reserved]);
   $db->commit();return ['operation_id'=>$operationId,'state'=>'CHARGED','charged_cents'=>$charge,'released_cents'=>$release,'evidence_sha256'=>$evidence,'replayed'=>false];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
