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
  $db->beginTransaction();
  try {
   if($tenantId!==null)\AIVisiory\Security\Security::lockProjectAccess($db,$tenantId,$userId,$projectId,activeOnly:true);
   $result=self::reserveLocked($db,$userId,$projectId,$jobId,$serverQuote);
   $db->commit();return $result;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 private static function reserveLocked(\PDO $db,int $userId,int $projectId,string $jobId,array $serverQuote):array {
  if(!$db->inTransaction())throw new \LogicException('RESERVATION_TRANSACTION_REQUIRED');
  // The caller MUST load this quote from authoritative server pricing storage, never request JSON.
  $serviceId=$serverQuote['service_id'];$amount=$serverQuote['client_price_cents'];
  if($amount>100000000)throw new \DomainException('QUOTE_TOO_LARGE');
  $json=json_encode($serverQuote,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  if(strlen($json)>65535)throw new \DomainException('QUOTE_TOO_LARGE');
  $key=JobBillingPolicy::bindingKey($userId,$projectId,$jobId);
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
     return ['operation_id'=>(int)$op['id'],'state'=>$op['state'],'replayed'=>true,'charged_cents'=>(int)$op['charged_cents']];
    }
    JobBillingPolicy::assertBinding($job,$op,$serverQuote);
    if($linked!==false&&(int)$linked!==(int)$op['id'])throw new \DomainException('JOB_ALREADY_BOUND');
    if($linked===false){$s=$db->prepare('INSERT INTO offline_job_billing_links(user_id,project_id,job_id,operation_id) VALUES(?,?,?,?)');$s->execute([$userId,$projectId,$jobId,$op['id']]);}
    return ['operation_id'=>(int)$op['id'],'state'=>$op['state'],'replayed'=>true,'charged_cents'=>0];
   }
   if($linked!==false)throw new \DomainException('JOB_ALREADY_BOUND');
   JobBillingPolicy::assertBinding($job,['state'=>'RESERVED','service_id'=>$serviceId,'idempotency_key'=>$key,'quote_cents'=>$amount],$serverQuote);
   if($available<$amount)throw new \DomainException('INSUFFICIENT_FUNDS');
   SpendingLimit::check($db,$wallet,$amount);
   $s=$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents-?,reserved_cents=reserved_cents+?,version=version+1 WHERE id=? AND available_cents>=?');$s->execute([$amount,$amount,$wid,$amount]);if($s->rowCount()!==1)throw new \RuntimeException('WALLET_WRITE_CONFLICT');
   $s=$db->prepare("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,reserved_cents,state) VALUES(?,?,?,?,?,?,'RESERVED')");$s->execute([$wid,$serviceId,$key,$json,$amount,$amount]);$operationId=(int)$db->lastInsertId();
   $s=$db->prepare('INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)');$s->execute([$wid,$operationId,'reserve:'.$operationId,'RESERVE',-$amount,$amount]);
   $s=$db->prepare('INSERT INTO offline_job_billing_links(user_id,project_id,job_id,operation_id) VALUES(?,?,?,?)');$s->execute([$userId,$projectId,$jobId,$operationId]);
   return ['operation_id'=>$operationId,'state'=>'RESERVED','replayed'=>false,'charged_cents'=>0];
 }
 public static function batchServices():array {
  $ids=array_column(json_decode(file_get_contents(__DIR__.'/../../config/services.json'),true,64,JSON_THROW_ON_ERROR),'id');
  if(count($ids)!==35||count(array_unique($ids))!==35)throw new \DomainException('INVALID_SERVICE_CATALOG');
  return $ids;
 }
 /** Price or reserve the exact ordered set of report-bound jobs for one page.
  * A single consent token covers all prices, identities and report inputs.
  * Partial reports can only be rehearsed against the disposable demo wallet.
  */
 public static function batch(\PDO $db,int $tenant,int $user,int $project,int $page,array $ids,?string $token=null):array {
  if($db->inTransaction()||$page<1||!array_is_list($ids)||!$ids||count($ids)>35)
   throw new \InvalidArgumentException('INVALID_BATCH');
  foreach($ids as $id)if(!is_string($id)||!preg_match('/^report-[1-9][0-9]{0,18}$/D',$id))throw new \InvalidArgumentException('INVALID_JOB');
  if(count(array_unique($ids))!==count($ids))throw new \InvalidArgumentException('DUPLICATE_JOB');
  require_once __DIR__.'/MockWorkflow.php';
  require_once __DIR__.'/FixedJobQuoteRegistry.php';
  $allowed=self::batchServices();
  $mock=MockWorkflow::enabled($db);
  $secret=$mock?MockWorkflow::secret():(string)getenv('AIVISIORY_QUOTE_SIGNING_SECRET');
  if(strlen($secret)<32)throw new \DomainException('QUOTE_SIGNING_NOT_CONFIGURED');
  $db->beginTransaction();
  try{
   \AIVisiory\Security\Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $q=$db->prepare("SELECT j.service_id,j.status,r.state,HEX(r.input_sha256) AS digest
    FROM offline_analysis_jobs j JOIN service_runs r ON j.job_id=CONCAT('report-',r.id)
    AND j.service_id=r.service_id AND r.user_id=j.user_id AND r.project_id=j.project_id
    WHERE j.user_id=? AND j.project_id=? AND j.job_id=? AND r.tenant_id=? AND r.url_id=?");
   $lines=[];$total=0;$services=[];
   foreach($ids as $id){
    $q->execute([$user,$project,$id,$tenant,$page]);$row=$q->fetch(\PDO::FETCH_ASSOC);
    if(!$row||($token===null&&$row['status']!=='VALIDATED'))throw new \DomainException('JOB_NOT_QUOTABLE');
    if(!$mock&&$row['state']!=='COMPLETE')throw new \DomainException('REPORT_NOT_BILLABLE');
    $service=$row['service_id'];
    if(!in_array($service,$allowed,true))throw new \DomainException('UNPRICED_MODE');
    if(isset($services[$service]))throw new \DomainException('DUPLICATE_SERVICE');
    $services[$service]=true;
    $price=$mock?MockWorkflow::quote($service):FixedJobQuoteRegistry::commercial($service,__DIR__.'/../../config/verified_fixed_prices.json');
    $total+=$price['client_price_cents'];
    $lines[$id]=['quote'=>$price,'input'=>$row['digest']];
   }
   $binding=CanonicalJson::digest([$tenant,$page,$ids,$lines]);
   $batch=['service_id'=>'client_batch','billing_model'=>'FIXED_PRICE','price_status'=>'ESTIMATE_VERIFIED_INPUTS','currency'=>'USD','client_price_cents'=>$total];
   $now=time();$expires=$now+($mock?MockWorkflow::ttl():600);
   if($token===null){
    $consent=QuoteConfirmation::issue($user,$project,$binding,$batch,$expires,$secret);
    $db->commit();
    return ['quote'=>$batch,'items'=>array_map(static fn($line)=>$line['quote'],$lines),'mock'=>$mock,
      'confirmation_token'=>$consent,'expires_at'=>$expires,'requires_explicit_confirmation'=>true];
   }
   QuoteConfirmation::verify($token,$user,$project,$binding,$batch,$now,$secret);
   $reservations=[];
   foreach($lines as $id=>$line){
    $price=$line['quote']+['batch_digest'=>$binding];
    $reservations[$id]=self::reserveLocked($db,$user,$project,$id,$price);
   }
   QuoteConfirmation::verify($token,$user,$project,$binding,$batch,time(),$secret);
   $db->commit();
   return ['reservations'=>$reservations,'mock'=>$mock,'total_cents'=>$total,'currency'=>'USD'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
