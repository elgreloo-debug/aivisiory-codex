<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/OrderSnapshot.php';
use AIVisiory\ServiceWorkbench\OrderSnapshot;
$base=['start'=>'2026-01-01','end'=>'2026-01-02','model'=>'linear','currency'=>'USD'];
$touch=['id'=>'s1','url'=>'https://shop.test/p','channel'=>'organic','occurred_at'=>'2026-01-01T00:00:00Z'];
$order=['id'=>'07','currency'=>'USD','occurred_at'=>'2026-01-01T12:00:00Z','paid_cents'=>10000,
    'refund_cents'=>2001,'touchpoints'=>[$touch]];
$retry=['touchpoints'=>[array_reverse($touch,true)]]+$order;
$other=['id'=>'7','refund_cents'=>10000]+$order;
$r=OrderSnapshot::review($base+['orders'=>[$order,$retry,$other]]);
if($r['orders']!==2||$r['duplicates']!==1||$r['net_cents']!==7999||$r['average_net_cents']!==3999.5)
    throw new RuntimeException('Net amount, cents, or retry');
if(OrderSnapshot::review($base+['orders'=>[]])['average_net_cents']!==null)throw new RuntimeException('Empty average');
foreach([
    ['CONFLICTING_ORDER',['paid_cents'=>9999,'refund_cents'=>2000]],
    ['CONFLICTING_ORDER',['touchpoints'=>[['channel'=>'paid']+$touch]]],
    ['INVALID_INTEGER',['refund_cents'=>10001]],
    ['INVALID_INTEGER',['paid_cents'=>12.25]],
    ['MIXED_CURRENCY',['currency'=>'EUR']],
    ['AMBIGUOUS_ORDER_FIELDS',['revenue_cents'=>1]],
    ['AMBIGUOUS_TOUCH_FIELDS',['touchpoints'=>[['other'=>'unvalidated']+$touch]]],
    ['ORDER_OUTSIDE_PERIOD',['id'=>'other','occurred_at'=>'2026-01-03T12:00:00Z']],
    ['UNSUPPORTED_CURRENCY_MINOR_UNIT',[],['currency'=>'JPY']],
] as $case){
    try{
        OrderSnapshot::review(($case[2]??[])+$base+['orders'=>[$order,$case[1]+$order]]);
        throw new RuntimeException('Accepted '.$case[0]);
    }catch(InvalidArgumentException $e){if($e->getMessage()!==$case[0])throw $e;}
}
echo "PASS snapshot retries, cent amounts, full refund, zero orders and 9 rejected imports\n";

$priced=['price_parts_cents'=>[8000,1500,500],'costs_cents'=>[5000,3000]]+$order;
$review=static fn(...$rows)=>OrderSnapshot::review($base+['orders'=>$rows]);
$r=$review($priced,$priced);
if($r['price_reconciled']!==1||$r['net_less_costs_cents']!==-1||$r['orders_with_costs']!==1)
    throw new RuntimeException('Retry, refund or loss');
$r=$review($priced,['price_parts_cents'=>[9999]]+$other);
if($r['net_less_costs_cents']!==null||$r['price_mismatch']!==1)throw new RuntimeException('Incomplete costs');
$r=$review(['price_parts_cents'=>[10000,null],'costs_cents'=>[0]]+$order);
if($r['net_less_costs_cents']!==7999||$r['price_incomplete']!==1)throw new RuntimeException('Unknown fee or zero cost');
foreach([[null,-1],[],[1.2],['1'],['x'=>1],array_fill(0,101,0)] as $bad){
    try{$review(['costs_cents'=>$bad]+$order);throw new RuntimeException('Invalid expense accepted');}
    catch(InvalidArgumentException){}
}
try{$review($priced,['costs_cents'=>[1]]+$priced);throw new RuntimeException('Inconsistent retry');}
catch(InvalidArgumentException $e){if($e->getMessage()!=='CONFLICTING_ORDER')throw $e;}
echo "PASS fee breakdown, incomplete costs, retry conflict and negative margin\n";
