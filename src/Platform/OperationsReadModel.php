<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

/** Read-only platform operations views over existing, non-secret application data. */
final class OperationsReadModel {
 public static function load(\PDO $db,string $view):array {
  return match($view){
   'users'=>[
    ['key'=>'users','columns'=>['user_id','email','created_at','tenant_count'],'rows'=>self::rows($db,
     'SELECT u.id AS user_id,u.email,u.created_at,COUNT(DISTINCT tm.tenant_id) AS tenant_count FROM users u LEFT JOIN tenant_memberships tm ON tm.user_id=u.id AND tm.revoked_at IS NULL GROUP BY u.id,u.email,u.created_at ORDER BY u.id DESC LIMIT 100')]
   ],
   'projects'=>[
    ['key'=>'projects','columns'=>['project_id','tenant','hostname','url_count','created_at'],'rows'=>self::rows($db,
     'SELECT p.id AS project_id,t.name AS tenant,p.hostname,COUNT(DISTINCT pu.id) AS url_count,p.created_at FROM projects p INNER JOIN tenants t ON t.id=p.tenant_id LEFT JOIN project_urls pu ON pu.project_id=p.id AND pu.tenant_id=p.tenant_id GROUP BY p.id,t.name,p.hostname,p.created_at ORDER BY p.id DESC LIMIT 100')]
   ],
   'services'=>[
    ['key'=>'service_runs','columns'=>['service_id','state','run_count','issue_count','last_run'],'rows'=>self::rows($db,
     'SELECT service_id,state,COUNT(*) AS run_count,SUM(issues) AS issue_count,MAX(created_at) AS last_run FROM service_runs GROUP BY service_id,state ORDER BY service_id,state LIMIT 100')]
   ],
   'costs'=>[
    ['key'=>'provider_usage','columns'=>['provider','unit','units_30d','last_reported_day'],'rows'=>self::rows($db,
     'SELECT pc.display_name AS provider,pc.unit_name AS unit,COALESCE(SUM(CASE WHEN pud.usage_day>=DATE_SUB(CURRENT_DATE,INTERVAL 30 DAY) THEN pud.consumed_units ELSE 0 END),0) AS units_30d,MAX(pud.usage_day) AS last_reported_day FROM provider_catalog pc LEFT JOIN provider_usage_daily pud ON pud.provider_id=pc.id GROUP BY pc.id,pc.display_name,pc.unit_name ORDER BY pc.display_name LIMIT 100')],
    ['key'=>'price_drafts','columns'=>['service_id','cost_micro_usd','price_micro_usd','target_margin_bps','revision','updated_at'],'rows'=>self::rows($db,
     'SELECT service_id,cost_micro_usd,price_micro_usd,target_margin_bps,revision,updated_at FROM platform_service_price_drafts ORDER BY service_id LIMIT 100')]
   ],
   'billing'=>[
    ['key'=>'wallets','columns'=>['wallet_id','user_id','currency','available_cents','reserved_cents','operation_count','charged_cents'],'rows'=>self::rows($db,
     'SELECT wa.id AS wallet_id,wa.user_id,wa.currency,wa.available_cents,wa.reserved_cents,COUNT(DISTINCT bo.id) AS operation_count,COALESCE(SUM(bo.charged_cents),0) AS charged_cents FROM wallet_accounts wa LEFT JOIN billable_operations bo ON bo.wallet_id=wa.id GROUP BY wa.id,wa.user_id,wa.currency,wa.available_cents,wa.reserved_cents ORDER BY wa.id DESC LIMIT 100')],
    ['key'=>'topups','columns'=>['state','topup_count','amount_cents','last_created'],'rows'=>self::rows($db,
     'SELECT state,COUNT(*) AS topup_count,SUM(amount_cents) AS amount_cents,MAX(created_at) AS last_created FROM wallet_topups GROUP BY state ORDER BY state LIMIT 20')]
   ],
   'jobs'=>[
    ['key'=>'seo_jobs','columns'=>['job_type','status','job_count','last_updated'],'rows'=>self::rows($db,
     "SELECT 'seo' AS job_type,status,COUNT(*) AS job_count,MAX(updated_at) AS last_updated FROM seo_jobs GROUP BY status ORDER BY status LIMIT 20")],
    ['key'=>'offline_jobs','columns'=>['job_type','status','job_count','last_updated'],'rows'=>self::rows($db,
     "SELECT 'offline' AS job_type,status,COUNT(*) AS job_count,MAX(updated_at) AS last_updated FROM offline_analysis_jobs GROUP BY status ORDER BY status LIMIT 20")]
   ],
   'security'=>[
    ['key'=>'login_activity','columns'=>['activity_day','method','event_type','event_count'],'rows'=>self::rows($db,
     'SELECT DATE(created_at) AS activity_day,method,event_type,COUNT(*) AS event_count FROM login_events GROUP BY DATE(created_at),method,event_type ORDER BY activity_day DESC LIMIT 100')],
    ['key'=>'login_attempts','columns'=>['activity_day','outcome','attempt_count'],'rows'=>self::rows($db,
     "SELECT DATE(attempted_at) AS activity_day,CASE WHEN succeeded=1 THEN 'success' ELSE 'failed' END AS outcome,COUNT(*) AS attempt_count FROM login_attempts GROUP BY DATE(attempted_at),succeeded ORDER BY activity_day DESC LIMIT 100")],
    ['key'=>'platform_admins','columns'=>['admin_id','event','occurred_at'],'rows'=>self::rows($db,
     'SELECT admin_id,event,occurred_at FROM platform_admin_audit ORDER BY id DESC LIMIT 100')]
   ],
   'audit'=>[
    ['key'=>'audit_events','columns'=>['area','actor_id','event','occurred_at'],'rows'=>self::rows($db,
     "SELECT area,actor_id,event,occurred_at FROM (SELECT 'platform' AS area,admin_id AS actor_id,event,occurred_at FROM platform_admin_audit UNION ALL SELECT 'provider' AS area,admin_id AS actor_id,action AS event,occurred_at FROM platform_provider_audit UNION ALL SELECT 'provider_profile' AS area,admin_id AS actor_id,action AS event,occurred_at FROM platform_provider_profile_audit UNION ALL SELECT 'price_draft' AS area,actor_id,CONCAT('REVISION_',new_revision) AS event,occurred_at FROM platform_price_draft_audit) a ORDER BY occurred_at DESC LIMIT 100")]
   ],
   'reports'=>[
    ['key'=>'page_checks','columns'=>['report_day','report_count','issue_count','passed_count','last_check'],'rows'=>self::rows($db,
     'SELECT DATE(checked_at) AS report_day,COUNT(*) AS report_count,SUM(issues) AS issue_count,SUM(passed) AS passed_count,MAX(checked_at) AS last_check FROM seo_page_checks GROUP BY DATE(checked_at) ORDER BY report_day DESC LIMIT 100')]
   ],
   default=>throw new \InvalidArgumentException('UNKNOWN_OPERATIONS_VIEW'),
  };
 }
 private static function rows(\PDO $db,string $sql):array {$q=$db->query($sql);return $q->fetchAll(\PDO::FETCH_ASSOC);}
}
