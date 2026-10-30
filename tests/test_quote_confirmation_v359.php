<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/QuoteConfirmation.php';
use AIVisiory\Finance\QuoteConfirmation as Q;
$q=['service_id'=>'seo_audit','currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>100];$secret=str_repeat('s',32);
$t=Q::issue(1,2,'job_1',$q,2000,$secret);Q::verify($t,1,2,'job_1',$q,1999,$secret);
foreach([['job_2',$q,1999],['job_1',$q,2001],['job_1',array_replace($q,['client_price_cents'=>101]),1999]] as [$id,$quote,$now]){try{Q::verify($t,1,2,$id,$quote,$now,$secret);throw new RuntimeException('accepted invalid confirmation');}catch(DomainException $e){}}
try{Q::verify($t.'x',1,2,'job_1',$q,1999,$secret);throw new RuntimeException('tampered');}catch(DomainException $e){}
echo "PASS quote confirmation v359\n";
