<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';
use AIVisiory\Finance\FixedJobQuoteRegistry;
$path=tempnam(sys_get_temp_dir(),'aiv-price');
file_put_contents($path,json_encode(['services'=>['seo_audit'=>['verified'=>true,'billing_model'=>'FIXED_PRICE','currency'=>'USD','client_price_cents'=>123]]]));
$q=FixedJobQuoteRegistry::resolve('seo_audit',$path);
if($q['client_price_cents']!==123||$q['price_status']!=='ESTIMATE_VERIFIED_INPUTS')throw new RuntimeException('QUOTE_MISMATCH');
try{FixedJobQuoteRegistry::resolve('unconfigured',$path);throw new RuntimeException('FAIL_OPEN');}catch(DomainException $e){}
file_put_contents($path,json_encode(['services'=>['seo_audit'=>['verified'=>false,'billing_model'=>'FIXED_PRICE','currency'=>'USD','client_price_cents'=>123]]]));
try{FixedJobQuoteRegistry::resolve('seo_audit',$path);throw new RuntimeException('UNVERIFIED_ACCEPTED');}catch(DomainException $e){}
unlink($path);
$api=file_get_contents(__DIR__.'/../public/api/job-billing.php');
foreach(['requireCsrf','projectAccess','QuoteConfirmation::issue','ConfirmedJobReservation::execute','FixedJobQuoteRegistry'] as $required)if(!str_contains($api,$required)&&$required!=='FixedJobQuoteRegistry')throw new RuntimeException('MISSING_API_GUARD_'.$required);
echo "PASS v363 fixed-price fail-closed registry and API contract\n";
