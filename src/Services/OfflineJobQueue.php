<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/ProjectQueueLimits.php';require_once __DIR__.'/OfflineJobLifecycle.php';
require_once __DIR__.'/MySqlOfflineJobRepository.php';
/** Non-billable durable offline queue. Only a trusted worker may claim jobs. */
final class OfflineJobQueue {
 public const MAX_INPUT_BYTES=2097152;
 public static function encodeInput(array $input):string {
  if(!array_is_list($input) && count($input)>100)throw new \InvalidArgumentException('INPUT_TOO_COMPLEX');
  self::check($input,0);
  $json=json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  if(strlen($json)>self::MAX_INPUT_BYTES)throw new \LengthException('INPUT_TOO_LARGE');
  return $json;
 }
 private static function check(mixed $value,int $depth):void {
  if($depth>24)throw new \InvalidArgumentException('INPUT_TOO_DEEP');
  if(is_array($value)){
   if(count($value)>1000)throw new \InvalidArgumentException('INPUT_TOO_COMPLEX');
   foreach($value as $key=>$v){
    if(is_string($key)&&preg_match('/(?:password|secret|api[_-]?key|access[_-]?token|refresh[_-]?token|authorization|cookie)/i',$key))throw new \InvalidArgumentException('INPUT_CONTAINS_SECRET');
    self::check($v,$depth+1);
   }
  }elseif(is_float($value)&&!is_finite($value))throw new \InvalidArgumentException('INPUT_NONFINITE');
  elseif(!is_scalar($value)&&$value!==null)throw new \InvalidArgumentException('INPUT_UNSUPPORTED_TYPE');
 }
 public static function decodeInput(string $json):array {
  if(strlen($json)>self::MAX_INPUT_BYTES)throw new \LengthException('INPUT_TOO_LARGE');
  $data=json_decode($json,true,32,JSON_THROW_ON_ERROR);
  if(!is_array($data))throw new \InvalidArgumentException('INVALID_JOB_INPUT');
  self::encodeInput($data);
  return $data;
 }
 /** Caller holds the job lock and owns the transaction. */
 public static function persistInput(\PDO $db,int $user,int $project,string $job,string $json):void {
  if(!$db->inTransaction())throw new \LogicException('INPUT_TRANSACTION_REQUIRED');
  self::decodeInput($json);
  $table=strlen($json)<=65536?'offline_analysis_job_inputs':'offline_analysis_job_large_inputs';
  $q=$db->prepare('INSERT INTO '.$table.'(user_id,project_id,job_id,input_json) VALUES(?,?,?,?)');$q->execute([$user,$project,$job,$json]);
 }
 public static function readInput(\PDO $db,int $user,int $project,string $job):array {
  $q=$db->prepare('SELECT input_json FROM offline_analysis_job_inputs WHERE user_id=? AND project_id=? AND job_id=? UNION ALL SELECT input_json FROM offline_analysis_job_large_inputs WHERE user_id=? AND project_id=? AND job_id=?');$q->execute([$user,$project,$job,$user,$project,$job]);$rows=$q->fetchAll(\PDO::FETCH_COLUMN);
  if(count($rows)!==1)throw new \DomainException(count($rows)===0?'JOB_INPUT_MISSING':'JOB_INPUT_STORAGE_CONFLICT');
  return self::decodeInput($rows[0]);
 }
 private static function assertDb(\PDO $db):void {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_JOB_TRANSACTION');
 }
 /** Atomically persist input and advance CREATED -> VALIDATED; scoped by tenant caller. */
 public static function enqueue(\PDO $db,int $userId,int $projectId,string $jobId,array $input):array {
  self::assertDb($db);$json=self::encodeInput($input);
  $gate=ProjectQueueLimits::begin($db,'offline',$projectId);
  try {
   $select=$db->prepare('SELECT snapshot_json,revision FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');
   $select->execute([$userId,$projectId,$jobId]);$row=$select->fetch(\PDO::FETCH_ASSOC);
   if(!$row)throw new \DomainException('JOB_NOT_FOUND');
   $record=OfflineJobLifecycle::decodeSnapshot((string)$row['snapshot_json']);
   if($record['status']!=='CREATED'||$record['revision']!==0||(int)$row['revision']!==0)throw new \DomainException('JOB_NOT_NEW');
   ProjectQueueLimits::capacity($db,'offline',$projectId,false);$next=OfflineJobLifecycle::advance($record,'VALIDATED');
   self::persistInput($db,$userId,$projectId,$jobId,$json);
   $update=$db->prepare('UPDATE offline_analysis_jobs SET status=?,revision=?,snapshot_json=? WHERE user_id=? AND project_id=? AND job_id=? AND revision=0');
   $update->execute(['VALIDATED',1,OfflineJobLifecycle::encodeSnapshot($next),$userId,$projectId,$jobId]);
   if($update->rowCount()!==1)throw new \DomainException('STALE_JOB_REVISION');
   $db->commit();return $next;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{ProjectQueueLimits::release($db,$gate);}
 }
 /** Recheck report ownership and current memberships before acquiring its job lock.
  * Same membership -> report -> job order as JobBridge preparation.
  * Only the unlinked report path uses this method; other offline inputs are unchanged.
  */
 private static function lockReportAccess(\PDO $db,int $user,int $project,string $job):void {
  if(!str_starts_with($job,'report-'))return;
  if(!preg_match('/^report-([1-9][0-9]{0,18})$/D',$job,$m)||filter_var($m[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new \DomainException('JOB_NOT_FOUND');
  $q=$db->prepare('SELECT tenant_id FROM service_runs WHERE id=? AND project_id=? AND user_id=?');$q->execute([(int)$m[1],$project,$user]);$tenant=$q->fetchColumn();
  if($tenant===false)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
  require_once __DIR__.'/../Security.php';
  \AIVisiory\Security\Security::lockProjectAccess($db,(int)$tenant,$user,$project);
  $q=$db->prepare('SELECT tenant_id FROM service_runs WHERE id=? AND project_id=? AND user_id=? FOR UPDATE');$q->execute([(int)$m[1],$project,$user]);
  if($q->fetchColumn()!=$tenant)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
 }
 /** Claim exactly one validated job. The worker is responsible for execution and completion. */
 public static function claim(\PDO $db,int $userId,int $projectId,string $jobId):array {
  self::assertDb($db);$gate=ProjectQueueLimits::begin($db,'offline',$projectId);
  try {
   self::lockReportAccess($db,$userId,$projectId,$jobId);
   $select=$db->prepare('SELECT snapshot_json,revision FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');
   $select->execute([$userId,$projectId,$jobId]);$row=$select->fetch(\PDO::FETCH_ASSOC);
   if(!$row)throw new \DomainException('JOB_NOT_FOUND');
   $record=OfflineJobLifecycle::decodeSnapshot((string)$row['snapshot_json']);
   if($record['status']!=='VALIDATED'||$record['revision']!==1||(int)$row['revision']!==1)throw new \DomainException('JOB_NOT_CLAIMABLE');
   $input=self::readInput($db,$userId,$projectId,$jobId);
   ProjectQueueLimits::capacity($db,'offline',$projectId,true);$next=OfflineJobLifecycle::advance($record,'RUNNING');
   $update=$db->prepare('UPDATE offline_analysis_jobs SET status=?,revision=?,snapshot_json=? WHERE user_id=? AND project_id=? AND job_id=? AND revision=1');
   $update->execute(['RUNNING',2,OfflineJobLifecycle::encodeSnapshot($next),$userId,$projectId,$jobId]);
   if($update->rowCount()!==1)throw new \DomainException('STALE_JOB_REVISION');
   $db->commit();return ['record'=>$next,'input'=>$input];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{ProjectQueueLimits::release($db,$gate);}
 }
}
