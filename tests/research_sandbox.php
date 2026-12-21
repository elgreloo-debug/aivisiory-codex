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

// Exercise the same collector as the CLI without opening a socket or reading credentials.
$jobId='01234567-abcd-4012-9988-0123456789ab';
$walk=static function(mixed $posted,mixed $returned,bool $pending=false)use($plans,$r,$task,$queued,$fixtures):array {
    $base='https://sandbox.dataforseo.com/v3/';
    $calls=[];
    $collect=SandboxFeed::collect(static function(string $url,?array $body)use(&$calls,$base,$plans,$r,$task,$queued,$fixtures,$posted,$returned,$pending):array{
        $route=array_keys($plans)[count($calls)]??'result';
        $calls[]=$route;
        if($route==='result'){
            if(!is_string($posted)||$url!==$base.'business_data/google/reviews/task_get/'.$posted||$body!==null)
                throw new LogicException('Review lookup mismatch');
            if($pending)return $queued;
            $route='reviews';
        }else{
            if($body!==$plans[$route]['body']||$url!==$base.SandboxFeed::ROUTES[$route])
                throw new LogicException('Unexpected sandbox destination or payload');
            if($route==='reviews'){
                $post=$queued;
                $post['tasks'][0]['id']=$posted;
                return $post;
            }
        }
        $row=$route==='volume'?['search_volume'=>0]:$fixtures[$route][1];
        $result=$route==='volume'?[$row]:[['items'=>[$row]]];
        return ['tasks'=>[['id'=>$returned,'result'=>$result]+$task]]+$r;
    });
    if(count($calls)!==11||count($collect['counts'])!==10||count($collect['services'])!==37
       ||$collect['counts']['reviews']['rating']!==1||str_contains(json_encode($collect),$posted))
        throw new LogicException('Incorrect or unredacted summary');
    return $collect;
};
$collect=$walk($jobId,$jobId);
foreach([[$jobId,'11234567-abcd-4012-9988-0123456789ab'],[$jobId,null],[$jobId,[]],
         [str_repeat('-',36),$jobId],[[],$jobId],[$jobId,$jobId,true]] as $args){
    try{$walk(...$args);throw new LogicException('Accepted unrelated or pending review task');}
    catch(UnexpectedValueException $e){
        if(!in_array($e->getMessage(),['INVALID_TASK_ID','SANDBOX_TASK_FAILED','REVIEW_TASK_MISMATCH'],true))throw $e;
    }
}
echo "PASS 10 sandbox routes, 11 offline exchanges, review identity and 6 invalid jobs\n";
foreach (array_keys($plans) as $route) {
    $unrelated=['unexpected_field'=>'test'];
    $result=$route==='volume'?[$unrelated]:[['items'=>[$unrelated]]];
    try{
        SandboxFeed::metrics($route,['tasks'=>[['result'=>$result]+$task]]+$r);
        throw new LogicException('Unknown schema counted for '.$route);
    }catch(UnexpectedValueException $e){
        if(!in_array($e->getMessage(),['INVALID_SANDBOX_TYPE','UNRECOGNIZED_SANDBOX_ROW'],true))throw $e;
    }
}
echo "PASS foreign row schemas rejected on all 10 routes\n";

// Zero, a missing measurement and a negative flag carry different information.
$measureRows=static function(string $route,array $rows)use($r,$task):array {
    $payload=$route==='volume'?$rows:[['items'=>$rows]];
    return SandboxFeed::metrics($route,['tasks'=>[['result'=>$payload]+$task]]+$r);
};
$infoRows=[
    ['cpc'=>0.0],['search_volume'=>0],['monthly_searches'=>[$month(2026,1,0)]],
    ['search_volume'=>null,'cpc'=>null],['monthly_searches'=>[]],
    ['monthly_searches'=>[$month(2026,1,null)]],
];
$ads=$measureRows('volume',$infoRows);
$labs=$measureRows('ideas',array_map(static fn($v)=>['keyword'=>'demo','keyword_info'=>$v],$infoRows));
if ($ads!==['items'=>6,'search_volume'=>1,'monthly_searches'=>1,'cpc'=>1]
    || $labs!==['items'=>6,'keyword'=>6,'keyword_info'=>3])
    throw new RuntimeException('Demand coverage lost zero or counted missing data');
try {
    $measureRows('ideas',[['keyword_info'=>['unrelated'=>42]]]);
    throw new RuntimeException('Unexpected nested fields accepted');
} catch (UnexpectedValueException $e) {
    if ($e->getMessage()!=='UNRECOGNIZED_KEYWORD_INFO') throw $e;
}
$flags=['is_new','is_lost','is_broken','dofollow'];
$rows=[];
foreach ([true,false,null] as $value) $rows[]=array_fill_keys($flags,$value);
$rows[]=['is_new'=>false];
$links=$measureRows('links',$rows);
foreach ($flags as $flag) {
    if ($links[$flag]!==1||$links[$flag.'_known']!==($flag==='is_new'?3:2))
        throw new RuntimeException('Lost unknown flag '.$flag);
}
if (($collect['version']??null)!==2) throw new RuntimeException('Missing summary version');
$path=tempnam(sys_get_temp_dir(),'research-coverage-');
if (!$path) throw new Exception('tempfile');
try {
    putenv('AIVISIORY_SANDBOX_SUMMARY='.$path);
    $output=static function(array $summary,int $lang,int $id=60)use($path):string {
        file_put_contents($path,json_encode($summary,JSON_THROW_ON_ERROR));
        ob_start();
        SandboxFeed::display($id,static fn(string $s)=>explode('|',$s)[$lang]);
        return ob_get_clean();
    };
    $summary['version']=2;
    $summary['counts']['links']=$links;
    foreach (['да 1, нет 2, неизвестно 1','так 1, ні 2, невідомо 1','yes 1, no 2, unknown 1'] as $lang=>$label) {
        if (!str_contains($output($summary,$lang),'is_new '.$label)) throw new RuntimeException('Flag labels');
    }
    foreach ([-1,0,5,'2',null] as $bad) {
        $altered=$summary;
        $altered['counts']['links']['is_new_known']=$bad;
        if ($output($altered,2)!=='') throw new RuntimeException('Invalid coverage');
    }
    $legacy=$summary;
    foreach ($flags as $flag) unset($legacy['counts']['links'][$flag.'_known']);
    if ($output($legacy,2)!=='') throw new RuntimeException('V2 needs measured flags');
    unset($legacy['version']);
    if (!str_contains($output($legacy,2),'is_new yes 1, no —, unknown —')
        ||!str_contains($output($legacy,2,56),'Legacy counts')) throw new RuntimeException('Legacy precision');
    if ($output(['version'=>3]+$summary,2)!=='') throw new RuntimeException('Unknown schema');
} finally {
    putenv($before===false?'AIVISIORY_SANDBOX_SUMMARY':'AIVISIORY_SANDBOX_SUMMARY='.$before);
    unlink($path);
}
echo "PASS Ads and Labs coverage, four three-state link flags, localized display, legacy and malformed summaries\n";
