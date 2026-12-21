<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Study.php';
use AIVisiory\Research\{Study,ResearchImport};
function must(bool $ok):void {
    if(!$ok)throw new RuntimeException('Study assertion at '.debug_backtrace()[0]['line']);
}
function invalid(callable $f):void {
    try{$f();}catch(InvalidArgumentException|JsonException){return;}
    throw new RuntimeException('Accepted invalid input at '.debug_backtrace()[0]['line']);
}
$s=new Study('shop.example');
foreach($s::TYPES as $type=>$name){
    $rows=$s->examples($type);
    $result=$s->run($type,$rows);
    must($result['result']!==[]);
    foreach($result['result'] as $r)must(array_keys($r)===array_keys($result['result'][0]));
    must($s->run($type,[$rows[0],...$rows])['duplicates']===1);
    foreach([',',";","\t"] as $sep){
        $file=fopen('php://memory','w+');
        fputcsv($file,array_keys($rows[0]),$sep,'"','');
        foreach($rows as $r)fputcsv($file,array_map(fn($v)=>is_bool($v)?(int)$v:$v,$r),$sep,'"','');
        rewind($file);
        $parsed=ResearchImport::decode(stream_get_contents($file));
        must($s->run($type,$parsed)['result']===$result['result']);
        fclose($file);
    }
    foreach(['unknown'=>'x','date'=>'2026-02-30','url'=>'https://shop.example.fake/path'] as $k=>$v)
        invalid(fn()=>$s->run($type,[array_replace($rows[0],[$k=>$v]),$rows[1]]));
}
$calc=fn($type)=>$s->run($type,$s->examples($type))['result'];
must($calc(10)[1]['previous']==='https://shop.example/coffee');
$q=$s->examples(10)[0];
invalid(fn()=>$s->run(10,[array_replace($q,['zero'=>3,'searches'=>20])]));
must($s->run(10,[array_replace($q,['source'=>'panel','zero'=>3,'searches'=>20])])['result'][0]['zero %']===15.0);
must($calc(11)[0]['conflict']&&!$calc(11)[1]['conflict']&&$calc(11)[1]['cited']);
must($calc(12)[1]['classification']==='unverified agent');
must($calc(13)[0]['score']===100&&$calc(13)[1]['lost']===1&&$calc(13)[1]['mention']);
[$a,$b]=$s->examples(13);
must($s->run(13,[$a,array_replace($b,['code'=>503])])['result'][1]['action']==='retry');
must($s->run(13,[$a,array_replace($b,['date'=>'2026-03-04'])])['result'][1]['lost']===null);
invalid(fn()=>$s->run(13,[array_replace($a,['ip'=>'not an IP'])]));
must($calc(14)[1]['alert']&&$calc(14)[1]['rival Δ']===-5);
$set=[];
for($i=1;$i<=7;$i++)$set[]=array_replace($s->examples(14)[0],['date'=>"2026-03-0$i",'rank'=>4]);
must($s->run(14,$set)['result'][6]['visibility +1d']===25.0);
$set[3]['engine']='Bing';
must($s->run(14,$set)['result'][6]['visibility +1d']===null);
$set[3]['engine']='YouTube';
invalid(fn()=>$s->run(14,$set));
$set[3]['video']='demo';$set[3]['channel']='channel';
must($s->run(14,$set)['result'][3]['gscClicks']===null);
$money=$calc(15);
must($money[0]['amount']==120&&$money[1]['amount']==96);
foreach(['first','last','linear','GSC estimate'] as $model)
    must(array_sum(array_column(array_filter($money,fn($r)=>$r['model']===$model),'amount'))==120);
[$a,$b]=$s->examples(15);
invalid(fn()=>$s->run(15,[$a,array_replace($b,['currency'=>'EUR'])]));
must($calc(16)[1]['action']==='check collection'&&$calc(16)[0]['forecast']===515.0);
must($calc(17)[0]['effect']===25.0);
must($calc(18)[1]['action']==='missing');
must($calc(19)[0]['stage']==='draft');
must($calc(20)[1]['gap']===2);
[$a,$b]=$s->examples(20);
must($s->run(20,[$a,array_replace($b,['radius'=>4])])['result'][1]['gap']===null);
must(count($calc(21))===2);
echo "PASS study import formats, isolation, estimates, alerts and 12 workspaces\n";
$kw=['keyword'=>'How much is coffee?','keyword_info'=>['last_updated_time'=>'2026-03-03 12:00:00 +00:00','search_volume'=>32]];
$raw=['status_code'=>20000,'tasks'=>[['status_code'=>20000,'data'=>['keyword'=>'coffee'],'result'=>[
    ['location_code'=>2840,'language_code'=>'en','items'=>[$kw]],['location_code'=>2826,'language_code'=>'en','items'=>[['keyword_data'=>$kw]]]
]]]];
$convert=fn($type,$data)=>$s->run($type,AIVisiory\Research\StudySources::parse($type,json_encode($data),'shop.example'))['result'];
$terms=$convert(10,$raw);
must(count($terms)===2&&$terms[0]['question']&&$terms[0]['volume']===32&&$terms[0]['clicks']===null);
$raw['tasks'][0]['status_code']=40100;
invalid(fn()=>$convert(10,$raw));
$ga=['dimensionHeaders'=>array_map(fn($name)=>compact('name'),['date','hostName','landingPage','sessionSource','sessionMedium']),
    'metricHeaders'=>array_map(fn($name)=>compact('name'),['sessions','keyEvents','totalRevenue']),
    'metadata'=>['currencyCode'=>'USD'],'rows'=>[['dimensionValues'=>array_map(fn($value)=>compact('value'),['20260302','shop.example','/coffee','chatgpt.com','referral']),
    'metricValues'=>array_map(fn($value)=>compact('value'),['10','3','24.75'])]]];
$report=$convert(12,$ga);
must($report[0]['classification']==='AI referral'&&$report[0]['revenue']===24.75);
$ga['rows'][0]['dimensionValues'][1]['value']='foreign.example';
invalid(fn()=>$convert(12,$ga));
echo "PASS offline DataForSEO Labs and GA4 runReport formats\n";
$link=$s->examples(13)[0];
$peers=$s->run(13,[$link,array_replace($link,['source'=>'https://another.example/page'])])['result'];
must($peers[0]['same IP']===2&&$peers[0]['shared anchor']&&$peers[0]['confidence']==='medium');
$q=$s->examples(10)[0];
must($s->run(10,[$q,array_replace($q,['query'=>'HOW TO BREW COFFEE'])])['duplicates']===1);
echo "PASS shared signals and case-insensitive duplicate import\n";

$ga['rows'][0]['dimensionValues'][1]['value']='shop.example';
$ga['rowCount']=42;
$ga['metadata']+=['subjectToThresholding'=>true,'dataLossFromOtherRow'=>true,'samplingMetadatas'=>[['samplesReadCount'=>'20','samplingSpaceSize'=>'100']]];
foreach(['0.5','3.0','12.345678'] as $events){
    $ga['rows'][0]['metricValues'][1]['value']=$events;
    $r=$convert(12,$ga)[0];
    must((float)$r['events']===(float)$events&&$r['quality']==='PARTIAL, THRESHOLDED, GROUPED, SAMPLED');
}
invalid(fn()=>$convert(12,array_replace($ga,['rowCount'=>0])));
$ga['rows'][0]['metricValues'][1]['value']='1.0000001';
invalid(fn()=>$convert(12,$ga));
$fact=$s->examples(11)[0];
$rejected=array_replace($fact,['claim'=>$fact['approved'],'review'=>'rejected']);
$both=$s->run(11,[$rejected,$fact])['result'];
must($both[0]['action']==='rejected'&&$both[0]['suggestion']===null&&$both[1]['previous']===null);
$order=$s->examples(15)[0];
invalid(fn()=>$s->run(15,[array_replace($order,['currency'=>'JPY','amount'=>10.25])]));
foreach([['JPY',101,1,100],['KWD',1.234,0.001,1.233],['USD',1.25,0.01,1.24]] as [$currency,$amount,$refund,$net]){
    $data=$s->run(15,[array_replace($order,compact('currency','amount','refund'))])['result'];
    foreach(array_unique(array_column($data,'model')) as $model){
        $sum=array_sum(array_column(array_filter($data,fn($r)=>$r['model']===$model),'amount'));
        must(abs($net-$sum)<1e-8);
    }
}
$link=$s->examples(13)[0];
invalid(fn()=>$s->run(13,[array_replace($link,['code'=>103])]));
$timezone=date_default_timezone_get();
try{
    foreach(['UTC','America/Los_Angeles'] as $zone){
        date_default_timezone_set($zone);
        foreach(['2026-03-08','2026-11-01'] as $day){
            $start=new DateTimeImmutable($day);
            $next=$start->modify('+1 day')->format('Y-m-d');
            $stats=$s->run(13,[array_replace($link,['date'=>$day]),array_replace($link,['date'=>$next])])['result'][1];
            must($stats['interval days']==1&&$stats['lost']===0&&$stats['gained']===0);
            $ranks=[];
            for($i=6;$i>=0;$i--)$ranks[]=array_replace($s->examples(14)[0],['date'=>$start->modify("-$i days")->modify('+1 day')->format('Y-m-d')]);
            must($s->run(14,$ranks)['result'][6]['visibility +1d']===14.29);
        }
    }
}finally{date_default_timezone_set($timezone);}
echo "PASS GA4 partial imports and fractional events, currency splits, GEO rejection, interim HTTP, DST\n";
