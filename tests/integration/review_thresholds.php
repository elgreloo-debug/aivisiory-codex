<?php
declare(strict_types=1);
use AIVisiory\DataLifecycle\ReviewInventory;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/ReviewInventory.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);

// Independent contract. Project only the actual date columns into connection-local
// tables so no payment, journal, or provider records are created by this probe.
$matrix=[
    'reports'=>[
        'requested_at'=>'google_serp_snapshots',
        'created_at'=>'research_history service_runs local_page_reports page_set_reports project_comparison_reports network_analysis_runs offline_analysis_job_results',
        'checked_at'=>'seo_page_checks',
        'captured_at'=>'seo_page_link_snapshots seo_page_text_snapshots',
        'imported_at'=>'impact_daily_metrics',
    ],
    'source_files'=>['created_at'=>'service_import_sessions large_datasets offline_analysis_job_inputs offline_analysis_job_large_inputs'],
    'logs'=>[
        'recorded_at'=>'data_deletion_events project_lifecycle_events',
        'created_at'=>'login_events recommendation_events service_alerts user_notifications',
        'attempted_at'=>'login_attempts',
        'occurred_at'=>'operator_project_events ai_registry_review_events platform_admin_audit platform_price_draft_audit platform_provider_audit platform_provider_profile_audit',
    ],
    'financial_records'=>['created_at'=>'wallet_ledger billable_operations wallet_topups wallet_reconciliation_audit offline_job_billing_links operator_wallet_actions',
        'received_at'=>'payment_webhook_events'],
];
$f=new LargeDatasetFixture();
$db=$f->db;
$temps=[];
try {
    $db->exec("SET SESSION time_zone='+00:00'");
    foreach ($matrix as $category=>$columns) {
        foreach ($columns as $column=>$tables) foreach (explode(' ',$tables) as $table) {
            $db->exec("CREATE TEMPORARY TABLE `$table` AS SELECT `$column` FROM `$table` WHERE 0");
            $temps[$table]=$category;
            $insert=$db->prepare("INSERT INTO `$table` VALUES(FROM_UNIXTIME(?))");
            foreach ([-1,0,1] as $delta) $insert->execute([1800000000-180*86400+$delta]);
        }
    }
    if (count($temps)!==36) throw new RuntimeException('Unexpected review coverage');
    foreach ([-1,0,1,0] as $delta) {
        $db->exec('SET timestamp='.(1800000000+$delta));
        $result=ReviewInventory::count($db);
        if (!$result['read_only']||$result['deletion_authorized']||count($result['categories'])!==4)
            throw new RuntimeException('Invalid review mode');
        foreach ($temps as $table=>$category) {
            $group=$result['categories'][$category];
            if ($group['days']!==180||$group['at_or_over_threshold'][$table]!==2+$delta)
                throw new RuntimeException("Incorrect boundary $category/$table at $delta");
        }
    }
    echo "PASS 36 projected date columns, four groups, 144 threshold counts with replay\n";
} finally {
    $db->exec('SET timestamp=0');
    foreach ($temps as $table=>$category) $db->exec("DROP TEMPORARY TABLE `$table`");
    $f->cleanup();
}
