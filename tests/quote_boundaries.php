<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/DemoQuote.php';
use AIVisiory\Finance\{DemoQuote,TargetMarginPolicy};
$cat=DemoQuote::catalogue(__DIR__.'/../config/demo_prices_v61.json');
$zero=DemoQuote::calculate(1,['pagespeed'],$cat);
if($zero['estimated_price_cents']!==0||$zero['margin_audit']['estimated_margin_bps']!==null||
   $zero['margin_audit']['target_met']!==null||$zero['can_charge']||$zero['can_confirm']||$zero['can_reserve'])
    throw new RuntimeException('undefined zero revenue margin');
foreach([0,1,6999,7000,9999] as $bps){
    foreach([1,2,3,9999,10000,100000000] as $price){
        foreach([-1,0,1] as $offset){
            $cost=$price*(10000-$bps)+$offset;
            $audit=TargetMarginPolicy::calculate($cost,$price,$bps);
            if($audit['target_met']!==($offset<=0)||($audit['estimated_margin_bps']>=$bps)!==($offset<=0))
                throw new RuntimeException('rounding at target');
        }
    }
}
$big=DemoQuote::calculate(10000,['page_seo'],$cat,['page_seo'=>['cost_microusd'=>100000000]]);
if($big['estimated_price_cents']!==333333334||$big['can_charge'])throw new RuntimeException('large preview');
foreach([[[]],array_fill(0,36,'page_seo'),['pagespeed','pagespeed']] as $bad){
    try{DemoQuote::calculate(1,$bad,$cat);throw new LogicException('bad selection');}
    catch(InvalidArgumentException $expected){}
}
echo "PASS zero-cost PageSpeed, 90 margin boundaries, maximum input and invalid selections\n";
