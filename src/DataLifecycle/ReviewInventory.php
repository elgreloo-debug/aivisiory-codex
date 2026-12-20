<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/Policy.php';

/** Aggregate age counts for a trusted CLI operator. Never produces deletion candidates. */
final class ReviewInventory
{
    private const GROUPS = [
        'reports'=>['google_serp_snapshots','service_runs','local_page_reports','page_set_reports','project_comparison_reports'],
        'source_files'=>['service_import_sessions','large_datasets','offline_analysis_job_inputs'],
        'logs'=>['data_deletion_events','login_events','recommendation_events'],
        'financial_records'=>['wallet_ledger','billable_operations','payment_webhook_events'],
    ];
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
                        'data_deletion_events'=>'recorded_at',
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
