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
    'history'=>['backlinks',['backlinks'=>0,'date'=>'2026-01-01 00:00:00 +00:00']],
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

$invalidRows=[
    'volume'=>['search_volume'=>'0'], 'ideas'=>['keyword'=>'  '],
    'difficulty'=>['keyword_difficulty'=>101], 'links'=>['is_new'=>'false'],
    'organic'=>['type'=>42], 'history'=>['backlinks'=>-1],
    'content'=>['domain_rank'=>false], 'maps'=>['rating'=>['value'=>-1]],
    'grid'=>['title'=>[]], 'reviews'=>['rating'=>['value'=>'excellent']],
];
foreach ($invalidRows as $route=>$row) {
    $payload=$route==='volume'?[$row]:[['items'=>[$row]]];
    try {
        SandboxFeed::metrics($route,['tasks'=>[['result'=>$payload]+$task]]+$r);
        throw new Exception('invalid field counted for '.$route);
    } catch (UnexpectedValueException) {}
}
$summary=['timestamp'=>time(),'services'=>[],'counts'=>[]];
foreach ($plans as $route=>$plan) {
    $summary['counts'][$route]=SandboxFeed::metrics($route,$route==='volume'?$volume:$empty);
    foreach ($plan['services'] as $service=>$_) $summary['services'][$service][]=$route;
}
$path=tempnam(sys_get_temp_dir(),'research-test-');
if (!$path) throw new Exception('tempfile');
$before=getenv('AIVISIORY_SANDBOX_SUMMARY');
try {
    putenv('AIVISIORY_SANDBOX_SUMMARY='.$path);
    $render=static function(int $id,array $data)use($path):string{
        file_put_contents($path,json_encode($data,JSON_THROW_ON_ERROR));
        ob_start();
        SandboxFeed::display($id,static fn(string $s)=>$s);
        return ob_get_clean();
    };
    foreach (range(44,80) as $id) {
        $html=$render($id,$summary);
        if (!str_contains($html,'DataForSEO Sandbox')||substr_count($html,'<b>')!==count($summary['services'][$id]))
            throw new Exception('missing service '.$id);
    }
    foreach (['route','negative','overcount','foreign','missing','future','string','duplicate'] as $case) {
        $test=$summary;
        switch ($case) {
            case 'route': $test['services'][44]=['links']; break;
            case 'negative': $test['counts']['organic']['items']=-1; break;
            case 'overcount': $test['counts']['organic']['paid']=1; break;
            case 'foreign': $test['counts']['organic']['private_field']=123; break;
            case 'missing': unset($test['counts']['organic']['organic']); break;
            case 'future': $test['timestamp']+=3600; break;
            case 'string': $test['counts']['organic']['organic']='0'; break;
            case 'duplicate': $test['services'][44][]='organic'; break;
        }
        if ($render(44,$test)!=='') throw new Exception('unsafe summary '.$case);
    }
    if ($render(81,$summary)!=='') throw new Exception('wrong provider');
} finally {
    putenv($before===false?'AIVISIORY_SANDBOX_SUMMARY':'AIVISIORY_SANDBOX_SUMMARY='.$before);
    unlink($path);
}
echo "PASS 10 invalid metric types, 37 service summaries and malformed snapshot isolation\n";

$month=static fn($y,$m,$v)=>['year'=>$y,'month'=>$m,'search_volume'=>$v];
$series=[$month(2026,11,100),$month(2026,12,50),$month(2027,1,0),$month(2027,2,20),
    $month(2027,4,40),$month(2027,5,null),$month(2027,6,75)];
$expected=[['2026-11',100,'—'],['2026-12',50,-50.0],['2027-01',0,-100.0],['2027-02',20,'—'],
    ['2027-04',40,'—'],['2027-05','—','—'],['2027-06',75,'—']];
$sample=new AIVisiory\Research\Reports('demo.example',0,0,0,0,10,'en');
$sample->ideas[0]['trend']=array_reverse($series);
if($sample->report(56)[1]!==$expected)throw new RuntimeException('Calendar comparison mismatch');
$badSeries=[
    [$series[1],$series[1]],[$month('2026',1,10)],[$month(2026,0,10)],[$month(2026,13,10)],
    [$month(2026,1,-1)],[$month(2026,1,'0')],[['year'=>2026,'month'=>1]],[false],['bad'=>true],
];
foreach(['volume','ideas'] as $route){
    $measure=static function(array $values)use($route,$r,$task){
        $result=$route==='volume'?[$values]:[['items'=>[['keyword'=>'test','keyword_info'=>$values]]]];
        return SandboxFeed::metrics($route,['tasks'=>[['result'=>$result]+$task]]+$r);
    };
    $measure(['monthly_searches'=>$series,'search_volume'=>0,'cpc'=>0.0]);
    foreach([...array_map(fn($v)=>['monthly_searches'=>$v],$badSeries),['search_volume'=>-1],['cpc'=>'unknown']] as $values){
        try { $measure($values); throw new RuntimeException('Invalid nested demand accepted'); }
        catch (UnexpectedValueException) {}
    }
}
echo "PASS monthly calendar, gaps, null, zero and 22 invalid Ads/Labs rows\n";
