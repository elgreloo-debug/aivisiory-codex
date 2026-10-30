<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/OfflineJobLifecycle.php';
/** Read-only recovery triage. Never redispatches a RUNNING job or touches funds. */
final class OfflineJobRecoveryAudit {
 public static function classify(array $record,string $updatedAt,\DateTimeImmutable $now,int $staleSeconds=900):array {
  OfflineJobLifecycle::validate($record);
  if($staleSeconds<60||$staleSeconds>604800)throw new \InvalidArgumentException('INVALID_STALE_WINDOW');
  $time=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$updatedAt,new \DateTimeZone('UTC'));
  if(!$time||$time->format('Y-m-d H:i:s')!==$updatedAt)throw new \InvalidArgumentException('INVALID_UPDATE_TIME');
  $age=$now->getTimestamp()-$time->getTimestamp();
  if($age<0)throw new \DomainException('FUTURE_JOB_TIMESTAMP');
  $status=$record['status'];
  $action=match(true){
   $status==='RUNNING' && $age >= $staleSeconds=>'MANUAL_RECONCILIATION_REQUIRED',
   $status==='VALIDATED' && $age >= $staleSeconds=>'ELIGIBLE_FOR_TRUSTED_WORKER',
   $status==='CREATED' && $age >= $staleSeconds=>'AWAITING_INPUT',
   in_array($status,['SUCCEEDED','FAILED','REJECTED'],true)=>'TERMINAL',
   default=>'WAIT',
  };
  return ['job_id'=>$record['job_id'],'status'=>$status,'revision'=>$record['revision'],'age_seconds'=>$age,'action'=>$action,'safe_to_auto_retry'=>false,'billable'=>false];
 }
 /** Tenant-scoped, bounded inspection only. Worker must not use this as a claim mechanism. */
 public static function scan(\PDO $db,int $userId,int $projectId,\DateTimeImmutable $now,int $staleSeconds=900,int $limit=100):array {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($userId<1||$projectId<1||$limit<1||$limit>500)throw new \InvalidArgumentException('INVALID_SCAN_SCOPE');
  if($db->inTransaction())throw new \DomainException('NESTED_SCAN_TRANSACTION');
  $stmt=$db->prepare('SELECT snapshot_json,updated_at FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND status IN (\'CREATED\',\'VALIDATED\',\'RUNNING\') ORDER BY updated_at ASC LIMIT '.(int)$limit);
  $stmt->execute([$userId,$projectId]);$out=[];
  while($row=$stmt->fetch(\PDO::FETCH_ASSOC)){
   $record=OfflineJobLifecycle::decodeSnapshot((string)$row['snapshot_json']);
   $out[]=self::classify($record,(string)$row['updated_at'],$now,$staleSeconds);
  }
  return $out;
 }
}
