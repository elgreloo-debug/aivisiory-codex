<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/ConfirmedJobReservation.php';
use AIVisiory\Finance\QuoteConfirmation;
function expectFail(callable $fn):void {try{$fn();throw new RuntimeException('EXPECTED_FAILURE');}catch(DomainException $e){if($e->getMessage()==='EXPECTED_FAILURE')throw $e;}}
$quote=['service_id'=>'seo_audit','currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>199];
$secret=str_repeat('k',32);$token=QuoteConfirmation::issue(1,2,'job-abc',$quote,2000,$secret);
QuoteConfirmation::verify($token,1,2,'job-abc',$quote,1999,$secret);
expectFail(static fn()=>QuoteConfirmation::verify($token,1,2,'job-abc',$quote,2001,$secret));
expectFail(static fn()=>QuoteConfirmation::verify($token,1,3,'job-abc',$quote,1999,$secret));
expectFail(static fn()=>QuoteConfirmation::verify($token,1,2,'job-abc',$quote+['ignored'=>1],1999,'wrong'.str_repeat('k',32)));
$changed=$quote;$changed['client_price_cents']=200;
expectFail(static fn()=>QuoteConfirmation::verify($token,1,2,'job-abc',$changed,1999,$secret));
$reflection=new ReflectionMethod(AIVisiory\Finance\ConfirmedJobReservation::class,'execute');
if($reflection->getNumberOfRequiredParameters()!==8)throw new RuntimeException('CONTRACT_CHANGED');
echo "PASS confirmed job reservation v361 (signed quote invariants and API contract)\n";
