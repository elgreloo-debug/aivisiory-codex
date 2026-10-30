<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobResultStore.php';
use AIVisiory\Services\OfflineJobResultStore;
use AIVisiory\Services\OfflineJobLifecycle;
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$record=OfflineJobLifecycle::create('job-1','seo_audit');
$record=OfflineJobLifecycle::advance($record,'VALIDATED');
$record=OfflineJobLifecycle::advance($record,'RUNNING');
check(OfflineJobLifecycle::advanceIfRevision($record,2,'SUCCEEDED')['status']==='SUCCEEDED','state machine');
$code=file_get_contents(__DIR__.'/../src/Services/OfflineJobResultStore.php');
check(str_contains($code,'FOR UPDATE'),'missing row lock');
check(str_contains($code,'beginTransaction()')&&str_contains($code,'rollBack()'),'missing transaction');
check(str_contains($code,'STALE_JOB_REVISION'),'missing optimistic revision check');
check(str_contains($code,'JOB_NOT_RUNNING'),'missing state guard');
check(str_contains($code,'JOB_RESULT_TOO_LARGE'),'missing size guard');
$ddl=file_get_contents(__DIR__.'/../sql/030_offline_analysis_job_results.sql');
check(str_contains($ddl,'FOREIGN KEY')&&str_contains($ddl,'PRIMARY KEY'),'missing integrity constraints');
$api=file_get_contents(__DIR__.'/../public/api/offline-jobs.php');
check(str_contains($api,'include_result')&&str_contains($api,'OfflineJobResultStore::read'),'missing API result read');
echo "PASS offline result storage contract v346 (static; no MySQL connected)\n";
