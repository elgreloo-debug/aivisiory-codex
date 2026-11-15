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
   $reviewRequired=(int)$db->query("SELECT COUNT(*) FROM offline_analysis_jobs j JOIN offline_job_billing_links l USING(user_id,project_id,job_id) JOIN billable_operations o ON o.id=l.operation_id WHERE o.state='REVIEW_REQUIRED'")->fetchColumn();
   $age=$db->query("SELECT COALESCE(MAX(TIMESTAMPDIFF(SECOND,created_at,UTC_TIMESTAMP())),0) FROM offline_analysis_jobs WHERE status='VALIDATED'")->fetchColumn();
   $seo=[];$seoStale=0;$seoPresent=$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='seo_jobs'")->fetchColumn();
   if($seoPresent){foreach($db->query('SELECT status,COUNT(*) AS n FROM seo_jobs GROUP BY status')->fetchAll(\PDO::FETCH_ASSOC) as $r)$seo[$r['status']]=(int)$r['n'];$q=$db->prepare("SELECT COUNT(*) FROM seo_jobs WHERE status='running' AND updated_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? SECOND)");$q->execute([$staleSeconds]);$seoStale=(int)$q->fetchColumn();$stale+=$seoStale;$seoAge=$db->query("SELECT COALESCE(MAX(TIMESTAMPDIFF(SECOND,created_at,UTC_TIMESTAMP())),0) FROM seo_jobs WHERE status='queued'")->fetchColumn();$age=max((int)$age,(int)$seoAge);}
   $groq=[];$present=$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='groq_execution_jobs'")->fetchColumn();
   if($present){foreach($db->query('SELECT state,COUNT(*) AS n FROM groq_execution_jobs GROUP BY state')->fetchAll(\PDO::FETCH_ASSOC) as $r)$groq[$r['state']]=(int)$r['n'];$q=$db->prepare("SELECT COUNT(*) FROM groq_execution_jobs WHERE state='RUNNING' AND started_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? SECOND)");$q->execute([$staleSeconds]);$stale+=(int)$q->fetchColumn();$unresolved+=$groq['REVIEW_REQUIRED']??0;$reviewRequired+=$groq['REVIEW_REQUIRED']??0;$groqAge=$db->query("SELECT COALESCE(MAX(TIMESTAMPDIFF(SECOND,confirmed_at,UTC_TIMESTAMP())),0) FROM groq_execution_jobs WHERE state='QUEUED'")->fetchColumn();$age=max((int)$age,(int)$groqAge);}
   $db->commit();return ['checked_at'=>gmdate('Y-m-d\TH:i:s\Z'),'queue_counts'=>$counts,'groq_counts'=>$groq,'seo_counts'=>$seo,'seo_stale_running'=>$seoStale,'oldest_pending_seconds'=>(int)$age,'stale_running'=>$stale,'terminal_unreconciled'=>$unresolved,'review_required'=>$reviewRequired,'requires_attention'=>$stale>0||$unresolved>0||$reviewRequired>0||(int)$age>900,'policy'=>'Read-only; stale RUNNING needs worker/dependency investigation before any financial action'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
