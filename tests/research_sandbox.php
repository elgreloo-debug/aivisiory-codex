<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/SandboxFeed.php';
use AIVisiory\Research\SandboxFeed;
$plans=SandboxFeed::plans();
$ids=[];
foreach ($plans as $route=>$plan) {
    if (!isset(SandboxFeed::ROUTES[$route]) || str_contains(json_encode($plan),'aivisiory.com')) throw new Exception('route');
    $ids+=$plan['services'];
}
ksort($ids);
if (array_keys($ids)!==range(44,80) || count($plans)!==10
    || $plans['ideas']['body'][0]['location_name']!=='United States') throw new Exception('coverage');
$task=['status_code'=>20000,'cost'=>0,'result'=>[['items'=>[['is_new'=>true],['is_new'=>false]]]]];
$r=['status_code'=>20000,'cost'=>0,'tasks_error'=>0,'tasks'=>[$task]];
if (SandboxFeed::metrics('links',$r)['is_new']!==1) throw new Exception('links');
foreach ([['cost'=>.002],['tasks_error'=>1],['tasks'=>[['status_code'=>40501]+$task]],['tasks'=>[$task,$task]]] as $bad) {
    try { SandboxFeed::metrics('links',$bad+$r); throw new Exception('accepted'); }
    catch (UnexpectedValueException) {}
}
echo "PASS 37 services, 10 sandbox plans, task status and cost guards\n";
