<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/JobBillingPolicy.php';
use AIVisiory\Finance\JobBillingPolicy;
function check(bool $condition,string $label):void{if(!$condition)throw new RuntimeException($label);}
$job=['user_id'=>2,'project_id'=>4,'job_id'=>'abc_123','service_id'=>'page_analyzer','status'=>'VALIDATED'];
$quote=['currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','service_id'=>'page_analyzer','client_price_cents'=>250];
$operation=['state'=>'RESERVED','service_id'=>'page_analyzer','idempotency_key'=>JobBillingPolicy::bindingKey(2,4,'abc_123'),'quote_cents'=>250];
JobBillingPolicy::assertBinding($job,$operation,$quote);
check(JobBillingPolicy::bindingKey(2,4,'abc_123')!==JobBillingPolicy::bindingKey(2,5,'abc_123'),'tenant isolation');
try{$bad=$operation;$bad['idempotency_key']=JobBillingPolicy::bindingKey(2,5,'abc_123');JobBillingPolicy::assertBinding($job,$bad,$quote);throw new RuntimeException('accepted cross-project');}catch(DomainException $e){check($e->getMessage()==='BINDING_KEY_MISMATCH','cross-project rejected');}
check(JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED','result_verified'=>false],['state'=>'RUNNING','reserved_cents'=>250],200)==='MANUAL_RECONCILIATION','unverified result blocked');
check(JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED','result_verified'=>true],['state'=>'RUNNING','reserved_cents'=>250],200)==='ELIGIBLE_FOR_TRANSACTIONAL_SETTLEMENT','verified result eligible');
check(JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED','result_verified'=>true],['state'=>'RUNNING','reserved_cents'=>250],251)==='MANUAL_RECONCILIATION','overcharge blocked');
check(JobBillingPolicy::settlementDecision(['status'=>'FAILED'],['state'=>'RESERVED','reserved_cents'=>250],0)==='ELIGIBLE_FOR_RESERVATION_RELEASE','failed unused release');
check(JobBillingPolicy::settlementDecision(['status'=>'FAILED'],['state'=>'RUNNING'],0)==='MANUAL_RECONCILIATION','running uncertainty');
check(JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED'],['state'=>'CHARGED','charged_cents'=>200],200)==='RECONCILE_EXISTING_CHARGE','double charge blocked');
echo "PASS job billing policy v352\n";
