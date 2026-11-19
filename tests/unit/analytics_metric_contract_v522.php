<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Analytics.php';
use AIVisiory\ServiceWorkbench\Analytics;
$n=0;
$check=static function(bool $condition,string $message)use(&$n):void{if(!$condition)throw new RuntimeException($message);$n++;};
$base=['start'=>'2026-10-01','end'=>'2026-10-31'];
$g=Analytics::gsc($base+['rows'=>[
 ['date'=>'2026-10-10','query'=>'alpha','url'=>'https://example.org/a','clicks'=>2,'impressions'=>10,'position'=>2],
 ['date'=>'2026-10-11','query'=>'beta','url'=>'https://example.org/b','clicks'=>3,'impressions'=>30,'position'=>4],
]]);
$check($g['metrics']['clicks']===5,'GSC clicks');
$check($g['metrics']['impressions']===40,'GSC impressions');
$check(abs($g['metrics']['ctr']-0.125)<1e-12,'GSC weighted CTR');
$check(abs($g['metrics']['position']-3.5)<1e-12,'GSC weighted position');
$empty=Analytics::gsc($base+['rows'=>[]]);
$check($empty['metrics']['ctr']===null&&$empty['metrics']['position']===null,'GSC empty ratios are null');
$ga=Analytics::ga4($base+['currency'=>'USD','rows'=>[
 ['date'=>'2026-10-10','url'=>'https://example.org/a','channel'=>'organic','sessions'=>10,'converted_sessions'=>2,'conversions'=>3,'revenue_cents'=>100],
 ['date'=>'2026-10-11','url'=>'https://example.org/a','channel'=>'organic','sessions'=>30,'converted_sessions'=>3,'conversions'=>5,'revenue_cents'=>200],
]]);
$check($ga['metrics']['sessions']===40&&$ga['metrics']['conversions']===8,'GA4 totals');
$check(abs($ga['metrics']['conversion_rate']-0.125)<1e-12,'GA4 session conversion rate');
$check($ga['metrics']['revenue_cents']===300,'GA4 currency integer');
$missing=Analytics::ga4($base+['currency'=>'USD','rows'=>[
 ['date'=>'2026-10-10','url'=>'https://example.org/a','channel'=>'organic','sessions'=>10,'conversions'=>2,'revenue_cents'=>100],
]]);
$check($missing['metrics']['converted_sessions']===null&&$missing['metrics']['conversion_rate']===null,'GA4 missing converted sessions not inferred');
$overflowRows=[];
for($i=1;$i<=10;$i++)$overflowRows[]=['date'=>sprintf('2026-10-%02d',$i),'query'=>'q'.$i,'url'=>'https://example.org/a','clicks'=>1000000000000,'impressions'=>1000000000000,'position'=>1000];
try{Analytics::gsc($base+['rows'=>$overflowRows]);throw new RuntimeException('overflow accepted');}
catch(InvalidArgumentException $e){$check($e->getMessage()==='METRIC_TOTAL_TOO_LARGE','GSC weighted-position overflow rejected');}
echo 'PASS '.$n." metric contract assertions\n";
