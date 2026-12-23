<?php
declare(strict_types=1);
use AIVisiory\Finance\{DemoQuote,FixedJobQuoteRegistry};
require_once __DIR__.'/../src/Finance/DemoQuote.php';
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';

$path=__DIR__.'/../config/demo_prices_v61.json';
$catalogue=DemoQuote::catalogue($path);
$ids=array_column(json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,64,JSON_THROW_ON_ERROR),'id');
if(count($ids)!==35 || count($catalogue['services'])!==35)throw new RuntimeException('Incomplete service catalogue');
$project=['robots_sitemap','backlinks','gsc','ga4','action_plan','history','monitoring','reports'];
foreach([1,17,10000] as $count){
    $sum=0;
    foreach($ids as $id){
        $quote=DemoQuote::calculate($count,[$id],$catalogue);
        $units=in_array($id,$project,true)?1:$count;
        $cost=$units*$catalogue['services'][$id]['cost_microusd'];
        $sum+=$cost;
        if($quote['items'][0]['units']!==$units || $quote['estimated_cost_microusd']!==$cost
            || $quote['estimated_price_cents']!==intdiv($cost+2999,3000)
            || $quote['can_confirm'] || $quote['can_reserve'] || $quote['can_charge'])throw new RuntimeException($id);
    }
    $batch=DemoQuote::calculate($count,$ids,$catalogue);
    if($batch['estimated_price_cents']!==intdiv($sum+2999,3000) || $batch['can_charge']
       || array_column($batch['items'],'service_id')!==$ids)throw new RuntimeException('Batch mismatch');
}
foreach($ids as $id){
    try{FixedJobQuoteRegistry::commercial($id,$path);throw new RuntimeException("Payable demo $id");}
    catch(DomainException $e){if($e->getMessage()!=='FIXED_PRICE_NOT_VERIFIED')throw $e;}
}
foreach(['per'=>'unknown','enabled'=>false,'cost_microusd'=>-1] as $field=>$bad){
    $broken=$catalogue;
    $broken['services']['reports'][$field]=$bad;
    try{DemoQuote::calculate(10,$ids,$broken);throw new RuntimeException("Partial quote $field");}
    catch(InvalidArgumentException|DomainException $e){}
}
echo "PASS 105 service quotes, 3 batches, 35 payment blocks, 3 invalid batches\n";
