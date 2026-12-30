<?php
declare(strict_types=1);
// Exercise the real Workbench gate against a private registry, never the checkout's prices.
if(PHP_SAPI!=='cli')exit(77);
$root=sys_get_temp_dir().'/preview-'.bin2hex(random_bytes(12));
$files=['ServiceWorkbench/BillingPolicy.php','Finance/FixedJobQuoteRegistry.php','Finance/TargetMarginPolicy.php'];
$path=$root.'/config/verified_fixed_prices.json';
$secret=getenv('AIVISIORY_QUOTE_SIGNING_SECRET');
if(!mkdir($root,0700))throw new RuntimeException('Private workspace unavailable');
try{
 foreach(['config','src','src/Finance','src/ServiceWorkbench'] as $dir)mkdir($root.'/'.$dir,0700);
 foreach($files as $name)if(!copy(__DIR__.'/../src/'.$name,$root.'/src/'.$name))throw new RuntimeException('Copy failure');
 require $root.'/src/ServiceWorkbench/BillingPolicy.php';
 $base=['verified'=>true,'billing_model'=>'FIXED_PRICE','currency'=>'USD','client_price_cents'=>10,
        'cost_reference'=>'receipt-123','max_variable_cost_micro_usd'=>30000,'valid_until_utc'=>gmdate('Y-m-d',time()+86400)];
 $cases=[
  'missing_reference'=>['cost_reference'=>null],
  'demo_reference'=>['cost_reference'=>'Demo-123'],
  'expired'=>['valid_until_utc'=>'2001-01-01'],
  'invalid_calendar'=>['valid_until_utc'=>'2099-02-29'],
  'above_cost_cap'=>['max_variable_cost_micro_usd'=>30001],
  'unknown_cost'=>['max_variable_cost_micro_usd'=>null],
  'unverified'=>['verified'=>false],
  'wrong_currency'=>['currency'=>'EUR'],
  'unsigned'=>[],
  'exact_margin'=>[],
 ];
 foreach($cases as $label=>$override){
  putenv('AIVISIORY_QUOTE_SIGNING_SECRET='.($label==='unsigned'?'':bin2hex(random_bytes(24))));
  file_put_contents($path,json_encode(['services'=>['page_seo'=>$override+$base]],JSON_THROW_ON_ERROR));
  $gate=AIVisiory\ServiceWorkbench\BillingPolicy::describe('page_seo');
  $allowed=$label==='exact_margin';
  if(($gate['state']==='QUOTE_REQUIRED')!==$allowed||($gate['quote']!==null)!==$allowed
    ||$gate['billable']!==false||$gate['charged_cents']!==0||
    ($allowed&&!in_array('explicit_confirmation',$gate['required_actions'],true)))
    throw new RuntimeException('Incorrect quote preview '.$label);
 }
 echo "PASS price dates, currency, cost, verification, signing and 70% margin boundary. No charges.\n";
}finally{
 putenv('AIVISIORY_QUOTE_SIGNING_SECRET'.($secret===false?'':'='.$secret));
 if(is_file($path))unlink($path);
 foreach($files as $name)if(is_file($root.'/src/'.$name))unlink($root.'/src/'.$name);
 foreach(['src/Finance','src/ServiceWorkbench','src','config'] as $dir)if(is_dir($root.'/'.$dir))rmdir($root.'/'.$dir);
 rmdir($root);
}
