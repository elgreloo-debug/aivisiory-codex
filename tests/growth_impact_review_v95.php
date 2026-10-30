<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Growth/ImpactReview.php';
use AIVisiory\Growth\ImpactReview;
$p=['verification'=>['baseline'=>['source'=>'GSC','impressions'=>100,'clicks'=>5,'average_position'=>12.0]]];
$a=['impressions'=>150,'clicks'=>12,'average_position'=>9.5];
$r=ImpactReview::compare($p,$a,'2026-09-30','2026-10-01','2026-10-20');
if($r['delta']['clicks']!==7.0||abs($r['delta']['ctr_percentage_points']-3)>0.0001||$r['causality']!=='NOT_ESTABLISHED'||$r['verified_fix']!==false)throw new RuntimeException('BAD_COMPARISON');
foreach([['2026-10-01','2026-10-01','2026-10-20'],['2026-09-30','2026-10-01','2026-09-29']] as $d){try{ImpactReview::compare($p,$a,...$d);throw new RuntimeException('OVERLAP_ACCEPTED');}catch(InvalidArgumentException $e){}}
try{ImpactReview::compare($p,['impressions'=>5,'clicks'=>6,'average_position'=>4],'2026-09-30','2026-10-01','2026-10-20');throw new RuntimeException('BAD_METRICS_ACCEPTED');}catch(InvalidArgumentException $e){}
echo "growth impact review v95: OK\n";
