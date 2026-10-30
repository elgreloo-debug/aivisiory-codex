<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalMonitoringEvaluator.php';
use AIVisiory\Services\LocalMonitoringEvaluator;
$rules=[
 ['id'=>'new','metric'=>'clicks','operator'=>'lt','threshold'=>100],
 ['id'=>'resolved','metric'=>'sessions','operator'=>'gt','threshold'=>500],
 ['id'=>'unknown','metric'=>'conversions','operator'=>'gt','threshold'=>10],
 ['id'=>'stable','metric'=>'impressions','operator'=>'gt','threshold'=>1000],
];
$r=LocalMonitoringEvaluator::evaluate($rules,['clicks'=>99,'sessions'=>500,'conversions'=>11,'impressions'=>1100],['clicks'=>100,'sessions'=>501,'impressions'=>1200]);
$transitions=array_column($r['result']['rules'],'transition','id');
if($transitions!==['new'=>'NEWLY_TRIGGERED','resolved'=>'RESOLVED','unknown'=>'UNKNOWN','stable'=>'UNCHANGED'])throw new RuntimeException('WRONG_TRANSITIONS:'.json_encode($transitions));
if($r['result']['newly_triggered_count']!==1||$r['result']['resolved_count']!==1||$r['billable']!==false)throw new RuntimeException('WRONG_COUNTS');
$r2=LocalMonitoringEvaluator::evaluate([['id'=>'a','metric'=>'clicks','operator'=>'lt','threshold'=>5]],[],['clicks'=>1]);
if($r2['result']['rules'][0]['transition']!=='UNKNOWN'||$r2['result']['missing_count']!==1)throw new RuntimeException('MISSING_DATA_NOT_UNKNOWN');
echo "PASS monitoring transitions v336\n";
