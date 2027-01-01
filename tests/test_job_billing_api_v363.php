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
foreach(['requireCsrf','ProjectRepository::activeProject','Pricing::commercial','QuoteConfirmation::issue','ConfirmedJobReservation::execute','FixedJobQuoteRegistry'] as $required)if(!str_contains($api,$required))throw new RuntimeException('MISSING_API_GUARD_'.$required);
echo "PASS v363 fixed-price fail-closed registry and API contract\n";
$entry=['verified'=>true,'currency'=>'USD','billing_model'=>'FIXED_PRICE','client_price_cents'=>10,
 'cost_reference'=>'QA-local-v363','max_variable_cost_micro_usd'=>30000,'valid_until_utc'=>gmdate('Y-m-d')];
$path=tempnam(sys_get_temp_dir(),'commercial');
try{
 foreach([[[],30000,null],[['cost_reference'=>null],0,'COST_REFERENCE_REQUIRED'],[['cost_reference'=>'demo'],0,'COST_REFERENCE_REQUIRED'],[[],30001,'COST_NOT_VERIFIED'],[['valid_until_utc'=>'2001-01-01'],1,'STALE_PRICE'],
          [['max_variable_cost_micro_usd'=>30001],1,'MARGIN_BELOW_TARGET'],[['max_variable_cost_micro_usd'=>0],0,'COST_NOT_VERIFIED']] as [$patch,$floor,$error]){
  file_put_contents($path,json_encode(['services'=>['page_seo'=>array_replace($entry,$patch)]]));
  try{
   $q=FixedJobQuoteRegistry::commercial('page_seo',$path,$floor);
   if($error!==null||$q['client_price_cents']!==10)throw new RuntimeException('UNSAFE_PRICE');
  }catch(DomainException $e){if($e->getMessage()!==$error)throw $e;}
 }
}finally{unlink($path);}
echo "PASS 70% floor, expiry and provider cost caps\n";
