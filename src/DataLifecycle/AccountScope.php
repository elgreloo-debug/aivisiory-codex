<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/DeletionEdges.php';

/** Explicit disposition for direct account references. No retention period implies erasure. */
final class AccountScope
{
    public const ERASE = ['user_preferences','account_tokens','account_mail_outbox','google_login_identities',
        'project_report_choices','google_serp_snapshots','user_notifications'];
    private const KEEP = [
        'REVOKE_ACCESS'=>['tenant_memberships','project_memberships','ai_registry_admin_permissions'],
        'PRIVATE_PROJECT_REPORTS'=>['local_page_reports','network_analysis_runs','page_set_reports',
            'project_comparison_reports','service_runs'],
        'SHARED_WORKSPACE_CONTENT'=>['groq_execution_jobs','large_datasets',
            'offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_job_results',
            'offline_analysis_jobs','seo_action_progress','seo_jobs',
            'seo_page_checks','service_import_sessions','service_monitor_rules'],
        'SUPPORT_RECORDS'=>['support_tickets'],
        'FINANCIAL_RECORDS'=>['offline_job_billing_links','wallet_accounts'],
        'SECURITY_AND_DELETION_AUDIT'=>['login_events'],
    ];
    // Descriptive only. Unlike KEEP, none of these tables is allowed a new
    // customer user_id without an explicit review of that relationship.
    private const INDIRECT = [
        'SHARED_WORKSPACE_CONTENT'=>['tenants','project_urls','impact_daily_metrics','recommendations',
            'seo_page_link_snapshots','seo_page_text_snapshots'],
        'PRIVATE_PROJECT_REPORTS'=>['service_alerts'],
        'FOLLOW_PARENT_IMPORT'=>['large_dataset_chunks','large_dataset_rows','service_import_chunks','service_import_row_keys'],
        'FINANCIAL_RECORDS'=>['billable_operations','operator_wallet_actions','payment_webhook_events',
            'wallet_ledger','wallet_reconciliation_audit','wallet_topups'],
        'SECURITY_AND_DELETION_AUDIT'=>['account_action_limits','login_attempts','seo_check_limits',
            'operator_project_events','platform_admin_audit','platform_price_draft_audit',
            'platform_provider_audit','platform_provider_profile_audit'],
        'LEGAL_HOLD_CONTROL'=>['data_legal_holds'],
        'OPERATOR_ACCESS_INDEPENDENT'=>['operator_project_access','platform_administrators'],
        'PLATFORM_CONFIGURATION'=>['ai_registry_review_state','blog_posts','data_lifecycle_mutex',
            'platform_provider_credentials','platform_provider_diagnostics','platform_provider_profiles',
            'platform_service_price_drafts','provider_catalog','provider_usage_daily',
            'schema_migration_integrity','schema_migrations','service_price_versions'],
    ];

    public static function reviewedTables():array {
        $names=array_merge(['users'],self::ERASE,...array_values(self::KEEP),...array_values(self::INDIRECT));
        foreach(array_keys(self::OTHER) as $field) $names[]=explode('.',$field,2)[0];
        return array_values(array_unique($names));
    }

    private const OTHER = [
        'data_deletion_events.actor_user_id'=>'SECURITY_AND_DELETION_AUDIT',
        'project_lifecycle_events.actor_user_id'=>'SECURITY_AND_DELETION_AUDIT',
        'project_lifecycle_events.before_archived_by_user_id'=>'SECURITY_AND_DELETION_AUDIT',
        'project_lifecycle_events.after_archived_by_user_id'=>'SECURITY_AND_DELETION_AUDIT',
        'recommendation_events.actor_user_id'=>'SHARED_WORKSPACE_CONTENT',
        'projects.archived_by_user_id'=>'SHARED_WORKSPACE_CONTENT',
        'growth_actions.created_by'=>'SHARED_WORKSPACE_CONTENT',
        'growth_actions.updated_by'=>'SHARED_WORKSPACE_CONTENT',
        'ai_registry_proposals.author_id'=>'SECURITY_AND_DELETION_AUDIT',
        'ai_registry_proposals.reviewer_id'=>'SECURITY_AND_DELETION_AUDIT',
        'ai_registry_review_events.actor_id'=>'SECURITY_AND_DELETION_AUDIT',
        'demo_service_prices.updated_by'=>'SECURITY_AND_DELETION_AUDIT',
        'support_ticket_messages.customer_user_id'=>'SUPPORT_RECORDS',
    ];

    // No FK in these historical operator records. Never match by numeric customer ID.
    private const PLATFORM_ONLY = [
        'operator_project_events.actor_id','operator_project_events.operator_id',
        'platform_provider_diagnostics.checked_by',
    ];

    public static function disposition(string $table):string
    {
        if ($table==='users') return 'PSEUDONYMIZE_LOGIN';
        if (in_array($table,self::ERASE,true)) return 'ERASE_AUTH_OR_CONNECTION';
        foreach (self::KEEP as $category=>$tables) if (in_array($table,$tables,true)) return $category;
        foreach (self::OTHER as $field=>$category) if (str_starts_with($field,$table.'.')) return $category;
        foreach (self::INDIRECT as $category=>$tables) if (in_array($table,$tables,true)) return $category;
        return 'RETENTION_REVIEW_REQUIRED';
    }

    /** A new field on an erased row could disappear even without a foreign key. */
    private static function changedClosureFields(\PDO $db):array
    {
        $tables=['users',...self::ERASE,...self::KEEP['REVOKE_ACCESS']];
        $expected=json_decode(file_get_contents(__DIR__.'/../../config/account_closure_fields.json'),true,8,JSON_THROW_ON_ERROR);
        if (!is_array($expected)||array_diff($tables,array_keys($expected))||array_diff(array_keys($expected),$tables))
            throw new \LogicException('INVALID_CLOSURE_CATALOG');
        $names=implode(',',array_fill(0,count($tables),'?'));
        $q=$db->prepare("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names)");
        $q->execute($tables);
        $changes=[];
        foreach ($q->fetchAll(\PDO::FETCH_NUM) as [$table,$column,$type]) {
            if (($expected[$table][$column]??null)!==$type) $changes[]="$table.$column";
            unset($expected[$table][$column]);
        }
        foreach ($expected as $table=>$columns)
            foreach ($columns as $column=>$type) $changes[]="$table.$column";
        return $changes;
    }

    /** Match both conventional user references and foreign keys with nonstandard names. */
    public static function unknown(\PDO $db):array
    {
        $sql="SELECT c.TABLE_NAME,c.COLUMN_NAME,k.REFERENCED_TABLE_NAME
              FROM information_schema.COLUMNS c
              JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
              LEFT JOIN information_schema.KEY_COLUMN_USAGE k ON k.TABLE_SCHEMA=c.TABLE_SCHEMA
                AND k.TABLE_NAME=c.TABLE_NAME AND k.COLUMN_NAME=c.COLUMN_NAME
                AND k.REFERENCED_TABLE_SCHEMA=c.TABLE_SCHEMA
              WHERE c.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'
                AND (k.REFERENCED_TABLE_NAME='users' OR c.COLUMN_NAME REGEXP '(^|_)user_id$'
                  OR LOWER(c.COLUMN_NAME) REGEXP '(^|_)(uid|(user|owner|actor|customer|creator|editor|author|reviewer|member|operator|assignee|recipient|sender|requester|approver|account)_(id|ref|key|uuid))$'
                  OR LOWER(c.COLUMN_NAME) REGEXP '(_by_id|_by_user|_to_id)$'
                  OR c.COLUMN_NAME IN ('created_by','updated_by','checked_by','approved_by','assigned_to',
                    'closed_by','deleted_by','revoked_by','requested_by','actor_id','author_id','reviewer_id',
                    'owner_id','operator_id'))
              ORDER BY c.TABLE_NAME,c.COLUMN_NAME";
        $known=self::OTHER;
        foreach (array_merge(self::ERASE,...array_values(self::KEEP)) as $table) $known[$table.'.user_id']=true;
        $references=[];
        foreach ($db->query($sql)->fetchAll(\PDO::FETCH_NUM) as [$table,$column,$target]) {
            $references[$table.'.'.$column][$target??'']=true;
        }
        $unknown=[];
        foreach ($references as $field=>$targets) {
            if (isset($known[$field])) continue;
            if (!isset($targets['users']) && !preg_match('/(^|[._])user_id$/i',$field)
                && (isset($targets['platform_administrators']) || in_array($field,self::PLATFORM_ONLY,true))) continue;
            $unknown[]=$field;
        }
        $unknown=array_values(array_unique([...$unknown,...self::changedClosureFields($db)]));
        sort($unknown,SORT_STRING);
        return $unknown;
    }
}
