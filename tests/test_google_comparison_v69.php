<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
use AIVisiory\Google\GoogleMetrics;
[$a,$b]=GoogleMetrics::priorDates('2026-10-01',7);
if($a!=='2026-09-24'||$b!=='2026-09-30')throw new RuntimeException('prior date');
$s=GoogleMetrics::summarize('GSC',[['clicks'=>2,'impressions'=>10,'position'=>3],['clicks'=>3,'impressions'=>30,'position'=>7]]);
if($s['ctr']!==12.5||$s['position']!==6.0)throw new RuntimeException('GSC weighted summary');
$s=GoogleMetrics::summarize('GA4',[['sessions'=>10,'active_users'=>8,'key_events'=>2.5]]);
if($s['key_events']!==2.5)throw new RuntimeException('GA4 event key');
$r=GoogleMetrics::normalizeGa4(['rows'=>[['dimensionValues'=>[['value'=>'20261010']],'metricValues'=>[['value'=>'5'],['value'=>'4'],['value'=>'3']]]]]);
if($r[0]['key_events']!==3.0)throw new RuntimeException('GA4 normalization');
echo "Google comparison v69 OK\n";
