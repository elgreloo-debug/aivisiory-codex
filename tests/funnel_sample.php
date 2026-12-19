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

$leads=['transition'=>'lead_qualification','leads'=>40,'pending'=>10,'qualified'=>12]
    +array_diff_key($sample,array_flip(['exposures','activation_ids']));
$r=FunnelSample::transition($leads);
if($r['completed_percent']!==40.0||$r['reviewed']!==30||$r['not_completed']!==18||$r['pending']!==10)
    throw new RuntimeException('Pending leads counted as rejections');
if(FunnelSample::transition(['pending'=>40,'qualified'=>0]+$leads)['reason']!=='NO_REVIEWED_LEADS')
    throw new RuntimeException('Empty reviewed denominator');
foreach([['qualified'=>31],['pending'=>41],['pending'=>null],['pending'=>-1]] as $invalid){
    try{FunnelSample::transition($invalid+$leads);throw new RuntimeException('Bad lead counts accepted');}
    catch(InvalidArgumentException){}
}
echo "PASS qualification denominator and unresolved leads\n";

$path=['transition'=>'purchase_path','views'=>100,'carts'=>30,'checkouts'=>15,'purchases'=>10]
    +array_diff_key($sample,array_flip(['exposures','activation_ids']));
$r=FunnelSample::transition($path);
if(!$r['consistent']||array_values($r['drop_counts'])!==[70,15,5]||$r['completed_percent']!==10.0)
    throw new RuntimeException('Purchase path losses');
foreach([['carts'=>101],['checkouts'=>31],['purchases'=>16],['closed'=>false],['end_cohort'=>'different']] as $change){
    $r=FunnelSample::transition($change+$path);
    if($r['consistent']!==(isset($change['closed'])||isset($change['end_cohort'])?null:false)
        ||isset($r['drop_counts'])||$r['completed_percent']!==null)throw new RuntimeException('Invalid path confidence');
}
echo "PASS purchase path, inconsistent counts, open window and mixed cohorts\n";

$event=['event'=>'DO_NOT_ECHO','visit'=>'07','percent'=>75];
$scroll=['transition'=>'scroll_depth','consented'=>true,'events'=>[$event,$event,
    ['event'=>'2','visit'=>'7','percent'=>74],['event'=>'3','visit'=>'07','percent'=>100]]]
    +array_diff_key($sample,array_flip(['exposures','activation_ids']));
$r=FunnelSample::transition($scroll);
if($r['visits_reaching_75']!==1||$r['observed_visits']!==2||str_contains(json_encode($r),'DO_NOT_ECHO'))
    throw new RuntimeException('Repeated depth or disclosure');
$form=['event'=>'try','visit'=>'07','action'=>'rejected'];
$attempts=['transition'=>'form_attempts','events'=>[$form,$form,['event'=>'b','action'=>'compare']+$form]]+$scroll;
$r=FunnelSample::transition($attempts);
if($r['rejected']!==1||$r['submissions']!==1||FunnelSample::transition(['closed'=>false]+$attempts)['rejected']!==null)
    throw new RuntimeException('Repeated or incomplete submissions');
foreach([['consented'=>false],['events'=>[$event,['percent'=>80]+$event]],['events'=>[['percent'=>101]+$event]],
    ['events'=>[['email'=>'private']+$event]],['transition'=>'form_attempts']] as $change){
    try{FunnelSample::transition($change+$scroll);throw new RuntimeException('Invalid event accepted');}
    catch(InvalidArgumentException){}
}
echo "PASS event privacy, repeated scroll depth, retries, invalid fields and consent\n";
