<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/OperationPricing.php';
use AIVisiory\Finance\OperationPricing;
$n=0;
foreach([0,1,2,3,10,37,100,999] as $cost)foreach([0,1,100,2999] as $variable)foreach([0,1,30] as $fixed){
 $q=OperationPricing::quote('page_seo',[['provider'=>'test','cost_cents'=>$cost,'status'=>'VERIFIED']],7000,$variable,$fixed);
 $price=$q['client_price_cents'];$fee=(int)ceil($price*$variable/10000)+$fixed;
 if($q['estimated_fee_cents']!==$fee||$q['estimated_profit_cents']!==$price-$cost-$fee)throw new RuntimeException('Inconsistent quote');
 if($price>0&&($price-$cost-$fee)*10000<$price*7000)throw new RuntimeException('Margin below target');
 // Independently brute-force lower prices for minimality in realistic small quotes.
 if($price<10000)for($candidate=0;$candidate<$price;$candidate++){
  if(($candidate-$cost-(int)ceil($candidate*$variable/10000)-$fixed)*10000 >= $candidate*7000)throw new RuntimeException('Nonminimal price');
 }
 $n++;
}
try{OperationPricing::quote('page_seo',[['provider'=>'test','cost_cents'=>intdiv(PHP_INT_MAX,10000),'status'=>'VERIFIED']],7000,2999);throw new RuntimeException('Unsafe product accepted');}catch(OverflowException $e){$n++;}
echo "PASS $n pricing grids: rounded fees, >=70% margin, minimal valid cents and overflow rejection\n";
