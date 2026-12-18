<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require 'tests/service_oracles32.php';
use AIVisiory\ServiceWorkbench\ServiceInputProtocol;
ServiceInputProtocol::validateSuppliedData(['x'=>str_repeat('a',1048568)]);
reject32(fn()=>ServiceInputProtocol::validateSuppliedData(['x'=>str_repeat('a',1048569)]),'INPUT_TOO_LARGE');
function edge32(string $name,string $path,mixed $good,mixed $bad):void{
    global $cases,$run;
    $id=explode('/',$name)[0];
    $data=$cases[$name];
    $item=&$data;
    foreach(explode('.',$path) as $part)$item=&$item[$part];
    $item=$good;
    assert32($run($id,$data)['status']==='PARTIAL',"$name $path");
    $item=$bad;
    reject32(fn()=>$run($id,$data));
    echo "PASS edge $name $path\n";
}
foreach(['search_intent','ai_page_analysis'] as $id){
    edge32("$id/base",'model',str_repeat('a',100),str_repeat('a',101));
    edge32("$id/base",'facts.0.id','f1','');
}
edge32('search_intent/html','query','ab','a');
edge32('ai_mentions/base','entity',str_repeat('x',200),str_repeat('x',201));
edge32('mobile/base','viewport_width',1,0);
edge32('mobile/base','viewport_width',10000,10001);
edge32('mobile/base','content_width',100000,100001);
edge32('rank_tracking/base','rows.0.position',1000,1001);
edge32('rank_tracking/base','rows.0.position',1,0);
edge32('keyword_recommendations/topic','topic',str_repeat('a',300),str_repeat('a',301));
foreach(['keyword_recommendations','keyword_research'] as $id)edge32("$id/base",'rows.0.volume',0,-1);
edge32('monitoring/schedule','schedule.interval_seconds',60,59);
edge32('monitoring/schedule','schedule.interval_seconds',86400,86401);
edge32('monitoring/base','rules.0.id',str_repeat('a',64),str_repeat('a',65));
foreach(['gsc','gsc_queries','cannibalization'] as $id){
    $row=$cases["$id/base"]['rows'][0];
    edge32("$id/base",'rows.0.clicks',$row['impressions'],$row['impressions']+1);
}
foreach(['gsc','ga4'] as $id)edge32("$id/native_envelope",'period.end','2026-10-31','2026-09-30');
edge32('revenue_attribution/base','orders.0.revenue_cents',-1,1.5);
edge32('ga4/base','rows.0.sessions',$cases['ga4/base']['rows'][0]['sessions'],-1);
foreach(['ctr_opportunities','ranking_opportunities'] as $id)edge32("$id/base",'gsc_metrics.0.clicks',0,-1);
foreach(['conversion_opportunities','post_fix_impact'] as $id)edge32("$id/base",'ga4.sessions',0,-1);
edge32('action_plan/base','findings.0.severity','critical','unknown');
edge32('growth_opportunities/base','history.0.date','2026-02-28','2026-02-29');
edge32('technical_seo/site_graph','site_graph.edges.0.to','https://example.org/a','https://other.example/a');
edge32('technical_seo/url_inventory','url_inventory.records.0.url','https://example.org/a','https://other.example/a');
foreach(['metadata','content'] as $id)edge32("$id/base",'html',str_repeat('<br>',10000),str_repeat('<br>',10001));
foreach(['history','reports'] as $id){
    $d=$cases["$id/base"];
    try{AIVisiory\ServiceWorkbench\Executor::run($id,$d,7,'en',[]);throw new RuntimeException('accepted missing context');}
    catch(LogicException $e){assert32(str_contains($e->getMessage(),'REQUIRED'),$id);}
}
echo "PASS absent server context and transport boundary\n";
foreach(['ctr_opportunities'=>[[2,100,10,1],[3,100,10,0],[0,99,10,0],[0,100,10.01,0],[0,0,1,0]],
         'ranking_opportunities'=>[[0,50,4,1],[0,50,20,1],[0,49,10,0],[0,50,3.99,0],[0,50,20.01,0]]] as $id=>$vectors){
    foreach($vectors as [$clicks,$impressions,$position,$expected]){
        $row=compact('clicks','impressions','position')+['query'=>'test'];
        $r=$run($id,['gsc_metrics'=>[$row]]);
        assert32($r['metrics']['opportunities']===$expected,$id.' threshold');
        reject32(fn()=>$run($id,['gsc_metrics'=>[$row,$row]]),'DUPLICATE_GSC_METRIC');
    }
    $rows=[];
    for($i=0;$i<1000;$i++)$rows[]=['query'=>"q$i",'clicks'=>0,'impressions'=>1,'position'=>1];
    assert32($run($id,['gsc_metrics'=>$rows])['metrics']['rows_checked']===1000,$id.' 1000');
    $rows[]=['query'=>'last']+$rows[0];
    reject32(fn()=>$run($id,['gsc_metrics'=>$rows]),'INVALID_GSC_METRICS');
    echo "PASS $id threshold and row ceiling\n";
}
foreach([['lt',19,1],['lt',20,0],['lt',21,0],['gt',19,0],['gt',20,0],['gt',21,1]] as [$operator,$reading,$expected]){
    $d=$cases['monitoring/base'];
    $d['rules'][0]['operator']=$operator;
    $d['readings']['clicks']=$reading;
    assert32($run('monitoring',$d)['metrics']['alerts']===$expected,'alert');
}
$d['readings']=[];
assert32($run('monitoring',$d)['metrics']['alerts']===null,'missing reading');
echo "PASS monitoring thresholds and missing data\n";
foreach(['en','ru','ua'] as $lang){
    $data=$cases['rank_tracking/base'];
    $row=$data['rows'][0];
    $data['rows']=[];
    $empty=$run('rank_tracking',$data);assert32($empty['status']==='NEEDS_DATA'&&$empty['metrics']['observations']===null,'empty snapshot');
    $data['rows']=[$row,['position'=>1000]+$row];
    $r=AIVisiory\ServiceWorkbench\Executor::run('rank_tracking',$data,7,$lang,$ctx);
    assert32($r['metrics']===['observations'=>2,'ranked_urls'=>1],'positions vs distinct URLs');
    $data['rows'][]=$row;
    reject32(fn()=>$run('rank_tracking',$data),'DUPLICATE_RANK');
}
echo "PASS empty SERP, multiple positions and duplicate pair\n";
foreach(['competitor_analysis','content_gaps'] as $id){
    $data=$cases["$id/base"];
    $data['pages'][0]['url']='https://another.example/page';
    reject32(fn()=>$run($id,$data),'OWN_AND_COMPETITOR_EVIDENCE_REQUIRED');
    $data=$cases["$id/base"];
    $data['pages'][1]['keywords']=[' Foo ','fOO','brake parts','бар','БАР'];
    $r=$run($id,$data);
    assert32($r['detail']['gaps']===['foo','бар'],'unicode normalization');
    assert32($r['detail']['gap_evidence'][0]['competitor_coverage_percent']===100.0,'coverage');
    echo "PASS $id missing owner, lexical and Unicode normalization\n";
}
foreach([0.45,0.8,0.9] as $score){
    $lab['lighthouse_performance']=$score;
    $out=$run('pagespeed',$lab);
    $alerts=array_filter($out['checks'],fn($c)=>$c['code']==='POOR_CWV');
    assert32(count($alerts)===($score===0.9?0:1),'lab severity');
    assert32(!isset($out['metrics']['lcp_ms']),'lab fabricated field observations');
}
echo "PASS lab versus field source boundary\n";
