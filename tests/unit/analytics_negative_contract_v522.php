<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Analytics.php';
use AIVisiory\ServiceWorkbench\Analytics;
$base=['start'=>'2026-10-01','end'=>'2026-10-31'];
$g=['date'=>'2026-10-10','query'=>'test','url'=>'https://example.org/a','clicks'=>1,'impressions'=>10,'position'=>2];
$a=['date'=>'2026-10-10','url'=>'https://example.org/a','channel'=>'organic','sessions'=>10,'converted_sessions'=>2,'conversions'=>3,'revenue_cents'=>100];
$n=0;
$reject=static function(callable $action,string $code)use(&$n):void {
 try{$action();throw new RuntimeException('Expected rejection: '.$code);}
 catch(InvalidArgumentException $e){if($e->getMessage()!==$code)throw new RuntimeException('Unexpected error '.$e->getMessage().' expected '.$code);$n++;}
};
$reject(static fn()=>Analytics::gsc($base+['rows'=>[$g,$g]]),'DUPLICATE_GSC_ROW');
$reject(static fn()=>Analytics::gsc($base+['rows'=>[array_replace($g,['clicks'=>11])]]),'INCONSISTENT_GSC');
$reject(static fn()=>Analytics::gsc($base+['rows'=>[array_replace($g,['impressions'=>0,'clicks'=>0])]]),'POSITION_WITHOUT_IMPRESSIONS');
$reject(static fn()=>Analytics::gsc($base+['rows'=>[array_replace($g,['date'=>'2026-09-30'])]]),'ROW_OUTSIDE_PERIOD');
$reject(static fn()=>Analytics::ga4($base+['currency'=>'USD','rows'=>[$a,$a]]),'DUPLICATE_GA4_ROW');
$reject(static fn()=>Analytics::ga4($base+['currency'=>'USD','rows'=>[array_replace($a,['converted_sessions'=>11])]]),'INCONSISTENT_GA4');
$reject(static fn()=>Analytics::ga4($base+['currency'=>'USD','rows'=>[array_replace($a,['currency'=>'EUR'])]]),'INCONSISTENT_GA4');
$reject(static fn()=>Analytics::ga4($base+['currency'=>'USD','rows'=>[array_replace($a,['date'=>'2026-11-01'])]]),'ROW_OUTSIDE_PERIOD');
$g0=Analytics::gsc($base+['rows'=>[array_replace($g,['impressions'=>0,'clicks'=>0,'position'=>null])]]);
if($g0['metrics']['ctr']!==null||$g0['metrics']['position']!==null)throw new RuntimeException('zero impressions must produce null ratios');$n++;
$a0=Analytics::ga4($base+['currency'=>'USD','rows'=>[array_replace($a,['sessions'=>0,'converted_sessions'=>0])]]);
if($a0['metrics']['conversion_rate']!==null)throw new RuntimeException('zero sessions must produce null conversion rate');$n++;
echo 'PASS '.$n." negative contract assertions\n";
