<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/ArchivePage.php';

/** Read-only platform operations views over existing, non-secret application data. */
final class OperationsReadModel {
 private const WALLET_COLUMNS=['wallet_id','user_id','currency','available_cents','reserved_cents','operation_count',
  'charged_cents','refunded_cents','net_charged_cents'];
 // Aggregate independently. Joining each credit directly to the operation
 // would multiply its original charge when there are several partial credits.
 private const WALLET_TOTALS=<<<'SQL'
 SELECT w.id AS wallet_id,w.user_id,w.currency,w.available_cents,w.reserved_cents,
        COALESCE(o.operation_count,0) AS operation_count,
        COALESCE(o.charged,0) AS charged_cents,
        COALESCE(r.credited,0) AS refunded_cents,
        COALESCE(o.charged,0)-COALESCE(r.credited,0) AS net_charged_cents
 FROM wallet_accounts w
 LEFT JOIN (
     SELECT wallet_id,COUNT(*) AS operation_count,SUM(charged_cents) AS charged
     FROM billable_operations GROUP BY wallet_id
 ) o ON o.wallet_id=w.id
 LEFT JOIN (
     SELECT l.wallet_id,SUM(l.available_delta_cents) AS credited
     FROM wallet_ledger l
     JOIN billable_operations b ON b.id=l.operation_id AND b.wallet_id=l.wallet_id
     WHERE l.event_type='REFUND' GROUP BY l.wallet_id
 ) r ON r.wallet_id=w.id
 SQL;
 public static function load(\PDO $db,string $view,array|ArchivePage $input=[],?int $operator=null):array {
  $page=is_array($input)?new ArchivePage($input):$input;
  if($operator!==null&&($operator<1||!in_array($view,['projects','services','jobs','reports'],true)))
   throw new \RuntimeException('FORBIDDEN');
  // Apply the scope before grouping, filtering, sorting and page limits.
  $scope=static function(string $alias,bool $tenant=true)use($operator):string{
   if($operator===null)return '';
   $project=$alias==='p'?'p.id':$alias.'.project_id';
   $org=$tenant?' AND access_map.tenant_id='.$alias.'.tenant_id':'';
   return ' INNER JOIN operator_project_access access_map ON access_map.project_id='.$project.$org
    .' AND access_map.operator_id='.$operator
    ." INNER JOIN platform_administrators staff ON staff.id=access_map.operator_id AND staff.enabled=1 AND staff.role='operator'"
    .' INNER JOIN projects assigned ON assigned.id=access_map.project_id AND assigned.tenant_id=access_map.tenant_id AND assigned.archived_at IS NULL';
  };
  return match($view){
   'users'=>[
    ['key'=>'users','columns'=>['user_id','email','created_at','tenant_count'],'rows'=>$page->rows($db,
     'SELECT u.id AS user_id,u.email,u.created_at,COUNT(DISTINCT tm.tenant_id) AS tenant_count FROM users u LEFT JOIN tenant_memberships tm ON tm.user_id=u.id AND tm.revoked_at IS NULL GROUP BY u.id,u.email,u.created_at',['user_id','email','created_at','tenant_count'],'user_id','desc')]
   ],
   'projects'=>[
    ['key'=>'projects','columns'=>['project_id','tenant','hostname','url_count','created_at'],'rows'=>$page->rows($db,
     'SELECT p.id AS project_id,t.name AS tenant,p.hostname,COUNT(DISTINCT pu.id) AS url_count,p.created_at FROM projects p '.$scope('p').' INNER JOIN tenants t ON t.id=p.tenant_id LEFT JOIN project_urls pu ON pu.project_id=p.id AND pu.tenant_id=p.tenant_id GROUP BY p.id,t.name,p.hostname,p.created_at',['project_id','tenant','hostname','url_count','created_at'],'project_id','desc')]
   ],
   'services'=>[
    ['key'=>'service_runs','columns'=>['service_id','state','run_count','issue_count','last_run'],'rows'=>$page->rows($db,
     'SELECT service_id,state,COUNT(*) AS run_count,SUM(issues) AS issue_count,MAX(service_runs.created_at) AS last_run FROM service_runs '.$scope('service_runs').' GROUP BY service_id,state',['service_id','state','run_count','issue_count','last_run'],'service_id,state','asc')]
   ],
   'costs'=>[
    ['key'=>'provider_usage','columns'=>['provider','unit','units_30d','last_reported_day'],'rows'=>$page->rows($db,
     'SELECT pc.id AS _sort_id,pc.display_name AS provider,pc.unit_name AS unit,COALESCE(SUM(CASE WHEN pud.usage_day>=DATE_SUB(CURRENT_DATE,INTERVAL 29 DAY) THEN pud.consumed_units ELSE 0 END),0) AS units_30d,MAX(pud.usage_day) AS last_reported_day FROM provider_catalog pc LEFT JOIN provider_usage_daily pud ON pud.provider_id=pc.id AND pud.usage_day<=CURRENT_DATE GROUP BY pc.id,pc.display_name,pc.unit_name',['provider','unit','units_30d','last_reported_day'],'provider,_sort_id','asc')],
    ['key'=>'price_drafts','columns'=>['service_id','cost_micro_usd','price_micro_usd','target_margin_bps','revision','updated_at'],'rows'=>$page->rows($db,
     'SELECT service_id,cost_micro_usd,price_micro_usd,target_margin_bps,revision,updated_at FROM platform_service_price_drafts',['service_id','cost_micro_usd','price_micro_usd','target_margin_bps','revision','updated_at'],'service_id','asc')]
   ],
   'billing'=>[
    ['key'=>'wallets','columns'=>self::WALLET_COLUMNS,'rows'=>$page->rows($db,self::WALLET_TOTALS,self::WALLET_COLUMNS,'wallet_id','desc')],
    ['key'=>'topups','columns'=>['state','topup_count','amount_cents','last_created'],'rows'=>$page->rows($db,
     'SELECT state,COUNT(*) AS topup_count,SUM(amount_cents) AS amount_cents,MAX(created_at) AS last_created FROM wallet_topups GROUP BY state',['state','topup_count','amount_cents','last_created'],'state','asc')]
   ],
   'jobs'=>[
    ['key'=>'seo_jobs','columns'=>['job_type','status','job_count','last_updated'],'rows'=>$page->rows($db,
     "SELECT 'seo' AS job_type,status,COUNT(*) AS job_count,MAX(seo_jobs.updated_at) AS last_updated FROM seo_jobs ".$scope('seo_jobs')." GROUP BY status",['job_type','status','job_count','last_updated'],'status','asc')],
    ['key'=>'offline_jobs','columns'=>['job_type','status','job_count','last_updated'],'rows'=>$page->rows($db,
     "SELECT 'offline' AS job_type,status,COUNT(*) AS job_count,MAX(offline_analysis_jobs.updated_at) AS last_updated FROM offline_analysis_jobs ".$scope('offline_analysis_jobs',false)." GROUP BY status",['job_type','status','job_count','last_updated'],'status','asc')]
   ],
   'security'=>[
    ['key'=>'login_activity','columns'=>['activity_day','method','event_type','event_count'],'rows'=>$page->rows($db,
     'SELECT DATE(created_at) AS activity_day,method,event_type,COUNT(*) AS event_count FROM login_events GROUP BY DATE(created_at),method,event_type',['activity_day','method','event_type','event_count'],'activity_day,method,event_type','desc')],
    ['key'=>'login_attempts','columns'=>['activity_day','outcome','attempt_count'],'rows'=>$page->rows($db,
     "SELECT DATE(attempted_at) AS activity_day,CASE WHEN succeeded=1 THEN 'success' ELSE 'failed' END AS outcome,COUNT(*) AS attempt_count FROM login_attempts GROUP BY DATE(attempted_at),succeeded",['activity_day','outcome','attempt_count'],'activity_day,outcome','desc')],
    ['key'=>'platform_admins','columns'=>['admin_id','event','occurred_at'],'rows'=>$page->rows($db,
     'SELECT id AS _sort_id,admin_id,event,occurred_at FROM platform_admin_audit',['admin_id','event','occurred_at'],'_sort_id','desc')]
   ],
   'audit'=>[
    ['key'=>'audit_events','columns'=>['area','actor_id','event','occurred_at'],'rows'=>$page->rows($db,
     "SELECT _sort_id,area,actor_id,event,occurred_at FROM (SELECT 'platform' AS area,id AS _sort_id,admin_id AS actor_id,event,occurred_at FROM platform_admin_audit UNION ALL SELECT 'provider' AS area,id AS _sort_id,admin_id AS actor_id,action AS event,occurred_at FROM platform_provider_audit UNION ALL SELECT 'provider_profile' AS area,id AS _sort_id,admin_id AS actor_id,action AS event,occurred_at FROM platform_provider_profile_audit UNION ALL SELECT 'price_draft' AS area,id AS _sort_id,actor_id,CONCAT('REVISION_',new_revision) AS event,occurred_at FROM platform_price_draft_audit) a",['area','actor_id','event','occurred_at'],'occurred_at,area,_sort_id','desc')]
   ],
   'reports'=>[
    ['key'=>'page_checks','columns'=>['report_day','report_count','issue_count','passed_count','last_check'],'rows'=>$page->rows($db,
     'SELECT DATE(checked_at) AS report_day,COUNT(*) AS report_count,SUM(issues) AS issue_count,SUM(passed) AS passed_count,MAX(checked_at) AS last_check FROM seo_page_checks '.$scope('seo_page_checks').' GROUP BY DATE(checked_at)',['report_day','report_count','issue_count','passed_count','last_check'],'report_day','desc')]
   ],
   default=>throw new \InvalidArgumentException('UNKNOWN_OPERATIONS_VIEW'),
  };
 }
}
