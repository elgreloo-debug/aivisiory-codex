<?php
declare(strict_types=1);
namespace AIVisiory\Services;
final class JobHistory {
 public static function page(\PDO $db,int $user,int $project,int $page=1,string $status='all'):array {
  if(min($user,$project,$page)<1||$page>100000||!in_array($status,['all','CREATED','VALIDATED','RUNNING','SUCCEEDED','FAILED','REJECTED','REVIEW_REQUIRED','REFUNDED'],true))throw new \InvalidArgumentException('INVALID_JOB_FILTER');
  $where='j.user_id=? AND j.project_id=?';$args=[$user,$project];if($status==='REFUNDED'){$where.=" AND EXISTS(SELECT 1 FROM wallet_ledger rf WHERE rf.operation_id=o.id AND rf.wallet_id=o.wallet_id AND rf.event_type='REFUND')";}elseif($status==='REVIEW_REQUIRED'){$where.=" AND o.state='REVIEW_REQUIRED'";}elseif($status!=='all'){$where.=' AND j.status=?';$args[]=$status;}
  $join=' FROM offline_analysis_jobs j LEFT JOIN offline_job_billing_links l ON l.user_id=j.user_id AND l.project_id=j.project_id AND l.job_id=j.job_id LEFT JOIN billable_operations o ON o.id=l.operation_id';
  $q=$db->prepare('SELECT COUNT(*)'.$join.' WHERE '.$where);$q->execute($args);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
  $q=$db->prepare("SELECT j.job_id,j.service_id,j.status,j.created_at,j.updated_at,COALESCE(o.state,'NOT_BILLABLE') AS billing_status,COALESCE(o.charged_cents,0) AS charged_cents,COALESCE((SELECT SUM(rf.available_delta_cents) FROM wallet_ledger rf WHERE rf.operation_id=o.id AND rf.wallet_id=o.wallet_id AND rf.event_type='REFUND'),0) AS refunded_cents".$join.' WHERE '.$where.' ORDER BY j.id DESC LIMIT 20 OFFSET '.(($page-1)*20));$q->execute($args);$items=$q->fetchAll(\PDO::FETCH_ASSOC);foreach($items as &$row){$row['charged_cents']=(int)$row['charged_cents'];$row['refunded_cents']=(int)$row['refunded_cents'];}unset($row);
  return ['items'=>$items,'page'=>$page,'pages'=>$pages,'total'=>$total];
 }
}
