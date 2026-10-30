<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/OfflineJobLifecycle.php';
/** Persist verified offline results atomically with SUCCEEDED state. No billing. */
final class OfflineJobResultStore {
 public static function complete(\PDO $db,int $userId,int $projectId,string $jobId,int $expectedRevision,array $result):array {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_JOB_TRANSACTION');
  if($userId<1||$projectId<1||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new \InvalidArgumentException('INVALID_JOB_SCOPE');
  if($expectedRevision<0)throw new \InvalidArgumentException('INVALID_JOB_REVISION');
  // Reject resources, non-finite numbers, oversized or invalid UTF-8 before opening transaction.
  try {$json=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
  catch(\JsonException $e){throw new \InvalidArgumentException('INVALID_JOB_RESULT',0,$e);}
  if(strlen($json)>1048576)throw new \LengthException('JOB_RESULT_TOO_LARGE');
  $db->beginTransaction();
  try {
   $q=$db->prepare('SELECT snapshot_json,revision,status,service_id FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');
   $q->execute([$userId,$projectId,$jobId]);$row=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$row)throw new \DomainException('JOB_NOT_FOUND');
   $record=OfflineJobLifecycle::decodeSnapshot((string)$row['snapshot_json']);
   if($record['revision']!==(int)$row['revision']||$record['status']!==$row['status']||$record['service']!==$row['service_id'])throw new \DomainException('JOB_STORAGE_INTEGRITY_ERROR');
   if($record['status']!=='RUNNING')throw new \DomainException('JOB_NOT_RUNNING');
   $next=OfflineJobLifecycle::advanceIfRevision($record,$expectedRevision,'SUCCEEDED');
   $insert=$db->prepare('INSERT INTO offline_analysis_job_results(user_id,project_id,job_id,result_json) VALUES(?,?,?,?)');
   $insert->execute([$userId,$projectId,$jobId,$json]);
   $update=$db->prepare('UPDATE offline_analysis_jobs SET status=?,revision=?,snapshot_json=? WHERE user_id=? AND project_id=? AND job_id=? AND revision=?');
   $update->execute(['SUCCEEDED',$next['revision'],OfflineJobLifecycle::encodeSnapshot($next),$userId,$projectId,$jobId,$expectedRevision]);
   if($update->rowCount()!==1)throw new \DomainException('STALE_JOB_REVISION');
   $db->commit();return $next;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function read(\PDO $db,int $userId,int $projectId,string $jobId):?array {
  if($userId<1||$projectId<1||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new \InvalidArgumentException('INVALID_JOB_SCOPE');
  $q=$db->prepare('SELECT r.result_json FROM offline_analysis_job_results r INNER JOIN offline_analysis_jobs j ON j.user_id=r.user_id AND j.project_id=r.project_id AND j.job_id=r.job_id WHERE r.user_id=? AND r.project_id=? AND r.job_id=? AND j.status=?');
  $q->execute([$userId,$projectId,$jobId,'SUCCEEDED']);$json=$q->fetchColumn();
  if($json===false)return null;
  if(strlen((string)$json)>1048576)throw new \DomainException('JOB_RESULT_INTEGRITY_ERROR');
  try {$data=json_decode((string)$json,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \DomainException('JOB_RESULT_INTEGRITY_ERROR',0,$e);}
  if(!is_array($data))throw new \DomainException('JOB_RESULT_INTEGRITY_ERROR');
  return $data;
 }
}
