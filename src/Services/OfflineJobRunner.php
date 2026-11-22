<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/OfflineJobLifecycle.php';
require_once __DIR__.'/OfflineServiceGateway.php';
require_once __DIR__.'/MySqlOfflineJobRepository.php';
require_once __DIR__.'/OfflineJobResultStore.php';
require_once __DIR__.'/OfflineJobQueue.php';
require_once __DIR__.'/../Finance/OfflineJobStart.php';
/** Trusted offline execution only. Never accepts client-provided result or charges a wallet. */
final class OfflineJobRunner {
 /** Pure orchestration useful for deterministic tests; persistence is a separate boundary. */
 public static function evaluate(OfflineServiceGateway $gateway,array $record,array $input):array {
  OfflineJobLifecycle::validate($record);
  if($record['status']!=='RUNNING')throw new \DomainException('JOB_NOT_RUNNING');
  try {
   $result=$gateway->executeVerified($record['service'],$input);
   // Validate before persistence: no resources, non-finite numbers, or oversized payloads.
   $json=\AIVisiory\Serialization\Json::encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   if(strlen($json)>1048576)throw new \LengthException('JOB_RESULT_TOO_LARGE');
   return ['status'=>'SUCCEEDED','result'=>$result,'error'=>null];
  }catch(\Throwable $e){
   // Never leak exception details or credentials into persisted job history.
   return ['status'=>'FAILED','result'=>null,'error'=>'SERVICE_EXECUTION_FAILED'];
  }
 }
 /** Execute an already validated RUNNING job with a trusted server-side input.
  * The caller must authenticate the worker, verify project ownership and securely
  * obtain input from a trusted durable source. Never call from public HTTP input.
  */
 public static function runStored(\PDO $db,OfflineServiceGateway $gateway,int $userId,int $projectId,string $jobId,array $trustedInput):array {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_JOB_TRANSACTION');
  $record=MySqlOfflineJobRepository::read($db,$userId,$projectId,$jobId);
  if($record===null)throw new \DomainException('JOB_NOT_FOUND');
  if(str_starts_with($jobId,'report-')){
   require_once __DIR__.'/../ServiceWorkbench/JobBridge.php';
   try {$evaluation=['status'=>'SUCCEEDED','result'=>\AIVisiory\ServiceWorkbench\JobBridge::execute($record,$trustedInput,$projectId),'error'=>null];}
   catch(\Throwable $e){$evaluation=['status'=>'FAILED','result'=>null,'error'=>'SERVICE_EXECUTION_FAILED'];}
  }else $evaluation=self::evaluate($gateway,$record,$trustedInput);
  if($evaluation['status']==='SUCCEEDED'){
   $next=OfflineJobResultStore::complete($db,$userId,$projectId,$jobId,$record['revision'],$evaluation['result']);
  }else{
   $next=MySqlOfflineJobRepository::advance($db,$userId,$projectId,$jobId,$record['revision'],'FAILED',$evaluation['error']);
  }
  return ['job_id'=>$jobId,'status'=>$next['status'],'revision'=>$next['revision'],'billable'=>false];
 }
 /** Trusted worker entrypoint: claim durable input, then execute and persist.
  * No public HTTP request may call this method. No wallet operations.
  */
 public static function runQueued(\PDO $db,OfflineServiceGateway $gateway,int $userId,int $projectId,string $jobId):array {
  // Billing-linked jobs must advance their reservation and job state atomically.
  // Unlinked jobs retain the explicitly non-billable offline execution path.
  $linked=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?');
  $linked->execute([$userId,$projectId,$jobId]);
  $claimed=$linked->fetchColumn()!==false
   ? \AIVisiory\Finance\OfflineJobStart::claim($db,$userId,$projectId,$jobId)
   : OfflineJobQueue::claim($db,$userId,$projectId,$jobId);
  return self::runStored($db,$gateway,$userId,$projectId,$jobId,$claimed['input']);
 }

}
