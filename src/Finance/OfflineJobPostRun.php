<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/OfflineJobRecovery.php';
/** Trusted worker-only post-run reconciliation. Never creates a quote or a reserve. */
final class OfflineJobPostRun {
 public static function decide(string $status,bool $hasBillingLink):string {
  if(!in_array($status,['SUCCEEDED','FAILED','REJECTED','RUNNING','VALIDATED','CREATED'],true))throw new \InvalidArgumentException('INVALID_JOB_STATUS');
  if(!$hasBillingLink)return 'NO_BILLING_LINK';
  return in_array($status,['SUCCEEDED','FAILED','REJECTED'],true)?'RECONCILE':'DEFER';
 }
 /** The worker may only reconcile an existing, tenant-scoped binding; it never manufactures one. */
 public static function afterRun(\PDO $db,int $userId,int $projectId,string $jobId,string $status):array {
  JobBillingPolicy::bindingKey($userId,$projectId,$jobId);
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($db->inTransaction())throw new \DomainException('NESTED_POST_RUN_TRANSACTION');
  $s=$db->prepare('SELECT j.status FROM offline_analysis_jobs j WHERE j.user_id=? AND j.project_id=? AND j.job_id=?');
  $s->execute([$userId,$projectId,$jobId]);$actual=$s->fetchColumn();
  if(!is_string($actual)||$actual!==$status)throw new \DomainException('JOB_STATE_CHANGED');
  $s=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?');
  $s->execute([$userId,$projectId,$jobId]);$link=$s->fetchColumn();
  $decision=self::decide($actual,$link!==false);
  if($decision!=='RECONCILE')return ['decision'=>$decision,'charged'=>false];
  // Reconciliation itself locks wallet, operation, job and result in a consistent order.
  $result=OfflineJobRecovery::reconcile($db,$userId,$projectId,$jobId);
  return ['decision'=>'RECONCILED','result'=>$result];
 }
}
