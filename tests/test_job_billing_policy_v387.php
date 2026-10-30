<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/JobBillingPolicy.php';
use AIVisiory\Finance\JobBillingPolicy;
foreach (['200',200.0,'2e2',true,0,-1,null] as $invalid) {
 $decision=JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED'],['state'=>'CHARGED','charged_cents'=>$invalid],200);
 if($decision!=='MANUAL_RECONCILIATION')throw new RuntimeException('Invalid charged amount accepted: '.var_export($invalid,true));
}
foreach ([0,1,199,201] as $mismatch) {
 $decision=JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED'],['state'=>'CHARGED','charged_cents'=>200],$mismatch);
 if($decision!=='MANUAL_RECONCILIATION')throw new RuntimeException('Invalid replay accepted: '.$mismatch);
}
if(JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED'],['state'=>'CHARGED','charged_cents'=>200],200)!=='RECONCILE_EXISTING_CHARGE')throw new RuntimeException('Valid replay rejected');
$job=['user_id'=>2,'project_id'=>4,'job_id'=>'abc_123','service_id'=>'page_analyzer','status'=>'VALIDATED'];
$quote=['currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','service_id'=>'page_analyzer','client_price_cents'=>250];
$op=['state'=>'RESERVED','service_id'=>'page_analyzer','idempotency_key'=>JobBillingPolicy::bindingKey(2,4,'abc_123'),'quote_cents'=>250];
foreach (['user_id'=>['2',2.0,true,0,-1],'project_id'=>['4',4.0,0],'job_id'=>['../bad','',str_repeat('a',65)]] as $field=>$badValues) {
 foreach ($badValues as $bad) {
  $invalid=$job;$invalid[$field]=$bad;
  try {JobBillingPolicy::assertBinding($invalid,$op,$quote);throw new RuntimeException('Invalid scope accepted: '.$field);}
  catch (DomainException $e) {if($e->getMessage()!=='INVALID_JOB_SCOPE')throw $e;}
 }
}
JobBillingPolicy::assertBinding($job,$op,$quote);
echo "PASS billing strict replay and scope v387\n";
