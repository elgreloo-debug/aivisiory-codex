<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
use AIVisiory\Google\GoogleMetrics;
function check(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
[$a,$b]=GoogleMetrics::dates(28);check((new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days===27,'28 day range');
check(GoogleMetrics::gscPayload($a,$b)['dataState']==='final','final data');
check(GoogleMetrics::ga4Payload($a,$b)['metrics'][0]['name']==='sessions','GA4 sessions');
$g=GoogleMetrics::normalizeGsc(['rows'=>[['keys'=>['2026-10-01'],'clicks'=>12,'impressions'=>120,'ctr'=>0.1,'position'=>3.25]]]);check(count($g)===1&&$g[0]['ctr']===10.0,'GSC normalized');
$x=GoogleMetrics::normalizeGa4(['rows'=>[['dimensionValues'=>[['value'=>'20261001']],'metricValues'=>[['value'=>'15'],['value'=>'11'],['value'=>'2']]]]]);check($x[0]['sessions']===15&&$x[0]['date']==='2026-10-01','GA4 normalized');
check(GoogleMetrics::normalizeGsc(['rows'=>[['keys'=>['bad']]]])===[],'reject invalid dates');
echo "Google metrics v63 tests passed\n";
