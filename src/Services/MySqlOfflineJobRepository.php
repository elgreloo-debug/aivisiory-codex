<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/ProjectQueueLimits.php';require_once __DIR__.'/OfflineJobLifecycle.php';
/** Tenant-scoped persistence boundary. No wallet operations and no provider dispatch. */
final class MySqlOfflineJobRepository {
 private static function scope(int $userId,int $projectId):void {
  if($userId<1||$projectId<1)throw new \InvalidArgumentException('INVALID_JOB_SCOPE');
 }
 private static function assertDb(\PDO $db):void {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_JOB_TRANSACTION');
 }
 /** The caller must have already checked membership in the requested project. */
 public static function create(\PDO $db,int $userId,int $projectId,array $record):array {
  self::scope($userId,$projectId);self::assertDb($db);
  OfflineJobLifecycle::validate($record);
  if($record['revision']!==0||$record['status']!=='CREATED')throw new \DomainException('JOB_NOT_NEW');
  $json=OfflineJobLifecycle::encodeSnapshot($record);
  $stmt=$db->prepare('INSERT INTO offline_analysis_jobs(user_id,project_id,job_id,service_id,status,revision,snapshot_json) VALUES(?,?,?,?,?,?,?)');
  $stmt->execute([$userId,$projectId,$record['job_id'],$record['service'],$record['status'],0,$json]);
  return $record;
 }
 public static function read(\PDO $db,int $userId,int $projectId,string $jobId):?array {
  self::scope($userId,$projectId);self::assertJobId($jobId);
  $stmt=$db->prepare('SELECT snapshot_json,revision,status,service_id FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=?');
  $stmt->execute([$userId,$projectId,$jobId]);$row=$stmt->fetch(\PDO::FETCH_ASSOC);
  if(!$row)return null;
  return self::decodeRow($row);
 }
 private static function assertJobId(string $jobId):void {
  if(!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new \InvalidArgumentException('INVALID_JOB_IDENTITY');
 }
 private static function decodeRow(array $row):array {
  $record=OfflineJobLifecycle::decodeSnapshot((string)$row['snapshot_json']);
  if($record['revision']!==(int)$row['revision']||$record['status']!==$row['status']||$record['service']!==$row['service_id'])throw new \DomainException('JOB_STORAGE_INTEGRITY_ERROR');
  return $record;
 }
 /** Atomic optimistic revision update, scoped to user and project; never overwrites a concurrent writer. */
 public static function advance(\PDO $db,int $userId,int $projectId,string $jobId,int $expectedRevision,string $next,?string $error=null):array {
  self::scope($userId,$projectId);self::assertJobId($jobId);self::assertDb($db);
  if($expectedRevision<0)throw new \InvalidArgumentException('INVALID_JOB_REVISION');
  $gate=null;if(in_array($next,['VALIDATED','RUNNING'],true))$gate=ProjectQueueLimits::begin($db,'offline',$projectId);else $db->beginTransaction();
  try {
   $stmt=$db->prepare('SELECT snapshot_json,revision,status,service_id FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');
   $stmt->execute([$userId,$projectId,$jobId]);$row=$stmt->fetch(\PDO::FETCH_ASSOC);
   if(!$row)throw new \DomainException('JOB_NOT_FOUND');
   $record=self::decodeRow($row);
   $nextRecord=OfflineJobLifecycle::advanceIfRevision($record,$expectedRevision,$next,$error);
   if(in_array($next,['VALIDATED','RUNNING'],true))ProjectQueueLimits::capacity($db,'offline',$projectId,$next==='RUNNING');$json=OfflineJobLifecycle::encodeSnapshot($nextRecord);
   $update=$db->prepare('UPDATE offline_analysis_jobs SET status=?,revision=?,snapshot_json=? WHERE user_id=? AND project_id=? AND job_id=? AND revision=?');
   $update->execute([$nextRecord['status'],$nextRecord['revision'],$json,$userId,$projectId,$jobId,$expectedRevision]);
   if($update->rowCount()!==1)throw new \DomainException('STALE_JOB_REVISION');
   $db->commit();return $nextRecord;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{ProjectQueueLimits::release($db,$gate);}
 }
}
