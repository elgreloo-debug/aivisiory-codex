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
$malformed=[
    ['tasks_count'=>2]+$r,
    ['tasks'=>'invalid']+$r,
    ['tasks'=>[null]]+$r,
    ['tasks'=>[['result_count'=>2]+$task]]+$r,
    ['tasks'=>[['result'=>array_merge($task['result'],$task['result'])]+$task]]+$r,
    ['tasks'=>[['result'=>[['items_count'=>1]+$task['result'][0]]]+$task]]+$r,
    ['tasks'=>[['result'=>[['items'=>[false]]]]+$task]]+$r,
    ['tasks'=>[['result'=>[['items'=>[[]]]]]+$task]]+$r,
];
foreach ($malformed as $response) {
    try { SandboxFeed::metrics('links',$response); throw new Exception('accepted malformed envelope'); }
    catch (UnexpectedValueException) {}
}
$volume=['tasks_count'=>1,'tasks'=>[['result_count'=>2,'result'=>[['search_volume'=>0],['search_volume'=>null]]]+$task]]+$r;
if (SandboxFeed::metrics('volume',$volume)['search_volume']!==1) throw new Exception('zero volume');
$empty=['tasks'=>[['result_count'=>1,'result'=>[['items_count'=>0,'items'=>[]]]]+$task]]+$r;
if (SandboxFeed::metrics('links',$empty)['items']!==0) throw new Exception('empty result');
try { SandboxFeed::metrics('unknown',$r); throw new Exception('accepted unknown route'); }
catch (UnexpectedValueException) {}
$fixtures=[
    'organic'=>['organic',['type'=>'organic']],
    'ideas'=>['keyword',['keyword'=>'demo']],
    'difficulty'=>['keyword_difficulty',['keyword_difficulty'=>0]],
    'links'=>['dofollow',['dofollow'=>true]],
    'history'=>['backlinks',['backlinks'=>0]],
    'content'=>['domain',['domain'=>'demo.example']],
    'maps'=>['title',['title'=>'Example']],
    'grid'=>['title',['title'=>'Example']],
    'reviews'=>['rating',['rating'=>['value'=>4]]],
];
foreach ($fixtures as $route=>[$field,$item]) {
    $valid=['tasks_count'=>1,'tasks'=>[['result_count'=>1,'result'=>[
        ['items_count'=>1,'total_count'=>100,'items'=>[$item]]
    ]]+$task]]+$r;
    $counts=SandboxFeed::metrics($route,$valid);
    if ($counts['items']!==1||$counts[$field]!==1) throw new Exception('route '.$route);
}
$queued=['tasks_count'=>1,'tasks'=>[['status_code'=>20100,'cost'=>0,'result'=>null]]]+$r;
SandboxFeed::task($queued,20100);
try { SandboxFeed::metrics('reviews',$queued); throw new Exception('pending reviews counted'); }
catch (UnexpectedValueException) {}
echo "PASS 37 services, 10 sandbox plans and response shapes, status, cost and envelope guards\n";
