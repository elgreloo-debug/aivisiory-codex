<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/JobBillingPolicy.php';
use AIVisiory\Finance\JobBillingPolicy;
function verify(bool $condition,string $case):void {if(!$condition)throw new RuntimeException($case);}
$success=['status'=>'SUCCEEDED','result_verified'=>true];
foreach ([0,251] as $bad) verify(JobBillingPolicy::settlementDecision($success,['state'=>'RUNNING','reserved_cents'=>250],$bad)==='MANUAL_RECONCILIATION','invalid charge '.$bad);
foreach ([0,-1,'250',null] as $bad) verify(JobBillingPolicy::settlementDecision($success,['state'=>'RUNNING','reserved_cents'=>$bad],200)==='MANUAL_RECONCILIATION','invalid reservation');
verify(JobBillingPolicy::settlementDecision($success,['state'=>'RUNNING','reserved_cents'=>250],200)==='ELIGIBLE_FOR_TRANSACTIONAL_SETTLEMENT','valid charge');
verify(JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED'],['state'=>'CHARGED','charged_cents'=>200],200)==='RECONCILE_EXISTING_CHARGE','matching replay');
verify(JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED'],['state'=>'CHARGED','charged_cents'=>199],200)==='MANUAL_RECONCILIATION','conflicting replay');
verify(JobBillingPolicy::settlementDecision(['status'=>'FAILED'],['state'=>'CHARGED','charged_cents'=>200],200)==='MANUAL_RECONCILIATION','failed charged job');
verify(JobBillingPolicy::settlementDecision(['status'=>'FAILED'],['state'=>'RESERVED','reserved_cents'=>0],0)==='MANUAL_RECONCILIATION','invalid release');
try {JobBillingPolicy::settlementDecision($success,['state'=>'RUNNING','reserved_cents'=>250],-1);throw new RuntimeException('negative accepted');}catch(InvalidArgumentException $e){}
echo "PASS billing policy v386\n";
