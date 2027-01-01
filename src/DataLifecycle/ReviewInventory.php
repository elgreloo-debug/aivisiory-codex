<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/Policy.php';

/** Aggregate age counts for a trusted CLI operator. Never produces deletion candidates. */
final class ReviewInventory
{
    private const GROUPS = [
        'reports'=>['research_history','google_serp_snapshots','service_runs','local_page_reports','page_set_reports',
            'project_comparison_reports','network_analysis_runs','offline_analysis_job_results',
            'seo_page_checks','seo_page_link_snapshots','seo_page_text_snapshots','impact_daily_metrics'],
        'source_files'=>['service_import_sessions','large_datasets','offline_analysis_job_inputs',
            'offline_analysis_job_large_inputs'],
        'logs'=>['data_deletion_events','login_events','recommendation_events','project_lifecycle_events',
            'operator_project_events','login_attempts','ai_registry_review_events','platform_admin_audit',
            'platform_price_draft_audit','platform_provider_audit','platform_provider_profile_audit',
            'service_alerts','user_notifications'],
        'financial_records'=>['wallet_ledger','billable_operations','payment_webhook_events','wallet_topups',
            'wallet_reconciliation_audit','offline_job_billing_links','operator_wallet_actions'],
    ];
    // These tables are not independent age counts. Tags describe the scope
    // of this report, not an automatic expiry or a new retention period.
    private const OUTSIDE_COUNTS = [
        'PARENT_IMPORT'=>['large_dataset_chunks','large_dataset_rows','service_import_chunks','service_import_row_keys'],
        'ACCESS_AND_ACCOUNT'=>['account_action_limits','account_mail_outbox','account_tokens','google_login_identities',
            'client_pagespeed_keys','project_memberships','project_report_choices','tenant_memberships','user_preferences','users',
            'operator_project_access','ai_registry_admin_permissions','platform_administrators','seo_check_limits'],
        'WORKSPACE_STATE'=>['projects','project_urls','page_keywords','tenants','growth_actions','recommendations','seo_action_progress',
            'service_monitor_rules','groq_execution_jobs','offline_analysis_jobs','seo_jobs'],
        'SUPPORT_CASE'=>['support_tickets','support_ticket_messages'],
        'BALANCE_AND_PRICING'=>['wallet_accounts','demo_service_prices','platform_service_price_drafts','service_price_versions'],
        'LEGAL_HOLD'=>['data_legal_holds'],
        'PLATFORM_AND_OPERATIONS'=>['ai_registry_proposals','ai_registry_review_state','blog_posts','data_lifecycle_mutex',
            'platform_provider_credentials','platform_provider_diagnostics','platform_provider_profiles','provider_catalog',
            'provider_usage_daily','schema_migration_integrity','schema_migrations'],
    ];

    public static function coverage():array
    {
        $map=[];
        foreach (['age_category'=>self::GROUPS,'outside_counts'=>self::OUTSIDE_COUNTS] as $key=>$groups) {
            foreach ($groups as $group=>$tables) foreach ($tables as $table) {
                if (isset($map[$table])) throw new \LogicException('AMBIGUOUS_REVIEW_SCOPE');
                $map[$table]=[$key=>$group];
            }
        }
        return $map;
    }

    public static function count(\PDO $db): array
    {
        if($db->inTransaction())throw new \LogicException('OWN_TRANSACTION_REQUIRED');
        $periods=Policy::load()['retention_days'];
        $result=['read_only'=>true,'deletion_authorized'=>false,'scope'=>'DATABASE_AGE_COUNTS_ONLY_INCLUDES_PROTECTED_RECORDS'];
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $db->beginTransaction();
        try{
            $now=$db->query('SELECT UTC_TIMESTAMP()')->fetchColumn();
            $result['as_of_utc']=$now;
            $result['active_holds']=(int)$db->query('SELECT COUNT(*) FROM data_legal_holds WHERE released_at IS NULL')->fetchColumn();
            foreach(self::GROUPS as $category=>$tables){
                $days=$periods[$category]??null;
                if(!is_int($days)||$days<1||$days>36500)throw new \RuntimeException('INVALID_REVIEW_PERIOD');
                foreach($tables as $table){
                    $column=match($table){
                        'data_deletion_events','project_lifecycle_events'=>'recorded_at',
                        'operator_project_events','ai_registry_review_events','platform_admin_audit',
                        'platform_price_draft_audit','platform_provider_audit','platform_provider_profile_audit'=>'occurred_at',
                        'login_attempts'=>'attempted_at',
                        'seo_page_checks'=>'checked_at',
                        'seo_page_link_snapshots','seo_page_text_snapshots'=>'captured_at',
                        'impact_daily_metrics'=>'imported_at',
                        'google_serp_snapshots'=>'requested_at',
                        'payment_webhook_events'=>'received_at',
                        default=>'created_at'
                    };
                    $q=$db->prepare("SELECT /*+ MAX_EXECUTION_TIME(5000) */ COUNT(*) FROM `$table` WHERE `$column` <= DATE_SUB(?, INTERVAL $days DAY)");
                    $q->execute([$now]);
                    $result['categories'][$category]['days']=$days;
                    $result['categories'][$category]['at_or_over_threshold'][$table]=(int)$q->fetchColumn();
                }
            }
            $db->commit();
            return $result;
        }catch(\Throwable $e){
            if($db->inTransaction())$db->rollBack();
            throw $e;
        }
    }
}
