<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Analytics/FunnelSample.php';
use AIVisiory\Analytics\FunnelSample;

$sample=['transition'=>'cta','start'=>'2026-01-01','end'=>'2026-01-31','closed'=>true,
    'start_cohort'=>'DO_NOT_ECHO','end_cohort'=>'DO_NOT_ECHO','exposures'=>3,'activation_ids'=>['07','7','07']];
$result=FunnelSample::transition($sample);
if($result['completed']!==2||$result['not_completed']!==1||$result['completed_percent']!==66.6667||
    $result['not_completed_percent']!==33.3333||str_contains(json_encode($result),'DO_NOT_ECHO'))
    throw new RuntimeException('Deduplication or privacy');
foreach([
    'OPEN_WINDOW'=>['closed'=>false],
    'COHORT_MISMATCH'=>['end_cohort'=>'other'],
    'EMPTY_COHORT'=>['exposures'=>0,'activation_ids'=>[]],
] as $reason=>$change){
    $result=FunnelSample::transition($change+$sample);
    if($result['reason']!==$reason||$result['completed_percent']!==null||$result['not_completed']!==null||
        $result['not_completed_percent']!==null)throw new RuntimeException($reason);
}
foreach([['activation_ids'=>null],['activation_ids'=>['']],['exposures'=>1],['exposures'=>-1],['closed'=>1],
    ['end'=>'2025-01-01'],['start_cohort'=>''],['transition'=>'unknown'],['clicks'=>5]] as $bad){
    try{FunnelSample::transition($bad+$sample);throw new RuntimeException('Accepted invalid input');}
    catch(InvalidArgumentException $e){}
}
echo "PASS funnel, repeated IDs, 3 unmeasured cases, 9 invalid inputs\n";
