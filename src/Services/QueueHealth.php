<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Read-only operational view. Never retries, releases, or declares uncertain work failed. */
final class QueueHealth {
 public static function inspect(\PDO $db,int $staleSeconds=900):array {
  if($staleSeconds<60||$staleSeconds>86400)throw new \InvalidArgumentException('INVALID_STALE_THRESHOLD');
  if($db->inTransaction())throw new \DomainException('HEALTH_REQUIRES_OWN_SNAPSHOT');
  $db->beginTransaction();
  try{
   $counts=[];foreach($db->query('SELECT status,COUNT(*) AS n FROM offline_analysis_jobs GROUP BY status')->fetchAll(\PDO::FETCH_ASSOC) as $r)$counts[$r['status']]=(int)$r['n'];
   $q=$db->prepare("SELECT COUNT(*) FROM offline_analysis_jobs WHERE status='RUNNING' AND updated_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? SECOND)");$q->execute([$staleSeconds]);$stale=(int)$q->fetchColumn();
   $unresolved=(int)$db->query("SELECT COUNT(*) FROM offline_analysis_jobs j JOIN offline_job_billing_links l USING(user_id,project_id,job_id) JOIN billable_operations o ON o.id=l.operation_id WHERE j.status IN ('SUCCEEDED','FAILED','REJECTED') AND o.state IN ('RESERVED','RUNNING','REVIEW_REQUIRED')")->fetchColumn();
   $age=$db->query("SELECT COALESCE(MAX(TIMESTAMPDIFF(SECOND,created_at,UTC_TIMESTAMP())),0) FROM offline_analysis_jobs WHERE status='VALIDATED'")->fetchColumn();
   $db->commit();return ['checked_at'=>gmdate('Y-m-d\TH:i:s\Z'),'queue_counts'=>$counts,'oldest_pending_seconds'=>(int)$age,'stale_running'=>$stale,'terminal_unreconciled'=>$unresolved,'requires_attention'=>$stale>0||$unresolved>0,'policy'=>'Read-only; stale RUNNING needs worker/dependency investigation before any financial action'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
