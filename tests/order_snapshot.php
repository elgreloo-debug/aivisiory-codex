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
