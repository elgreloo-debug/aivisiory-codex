<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/OfflineJobPostRun.php';
use AIVisiory\Finance\OfflineJobPostRun;
$cases=[['SUCCEEDED',false,'NO_BILLING_LINK'],['FAILED',false,'NO_BILLING_LINK'],['SUCCEEDED',true,'RECONCILE'],['FAILED',true,'RECONCILE'],['REJECTED',true,'RECONCILE'],['RUNNING',true,'DEFER'],['VALIDATED',true,'DEFER']];
foreach($cases as [$status,$linked,$expected]){if(OfflineJobPostRun::decide($status,$linked)!==$expected)throw new RuntimeException('FAILED:'.$status);}
try{OfflineJobPostRun::decide('UNKNOWN',true);throw new RuntimeException('INVALID_STATUS_ACCEPTED');}catch(InvalidArgumentException $expected){}
$source=file_get_contents(__DIR__.'/../src/Services/OfflineJobBatchWorker.php');
if(!str_contains($source,'OfflineJobPostRun::afterRun')||!str_contains($source,"'NEEDS_RECONCILIATION'"))throw new RuntimeException('WORKER_NOT_WIRED');
echo "PASS: post-run reconciliation decisions and worker wiring\n";
