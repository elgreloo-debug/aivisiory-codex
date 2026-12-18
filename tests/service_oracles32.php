<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,Store,ReportBudget,ServiceInputProtocol,View};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/support/ServiceCases32.php';
function assert32(bool $ok,string $scope):void{if(!$ok)throw new RuntimeException($scope);}
function reject32(callable $op,?string $reason=null):void{
    try{$op();}catch(InvalidArgumentException $e){
        if($reason!==null&&$e->getMessage()!==$reason)throw $e;
        return;
    }
    throw new RuntimeException("Expected rejection $reason");
}
$cases=cases32();
$ctx=['url'=>'https://example.org/page','records'=>[]];
$ctx['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,'en',$ctx)];
$run=static fn(string $id,array $data)=>Executor::run($id,$data,7,'en',$ctx);
foreach($cases as $name=>$data){
    $id=explode('/',$name)[0];
    $empty=$run($id,[]);
    $connections=['gsc','gsc_queries','ga4','rank_tracking','pagespeed','backlinks','ai_mentions','ai_page_analysis','search_intent'];
    $expected=$id==='history'?'PARTIAL':(in_array($id,$connections,true)?'NEEDS_CONNECTION':'NEEDS_DATA');
    assert32($empty['status']===$expected&&($id==='history'?$empty['metrics']['records']===0:!$empty['metrics']),"$name empty");
    reject32(fn()=>$run($id,['input'=>['access_token'=>'fixture']]),'SECRET_FIELD_NOT_ALLOWED');
    reject32(fn()=>$run($id,['value'=>INF]),'INVALID_METRIC');
    reject32(fn()=>$run($id,['x'=>str_repeat('a',1048569)]),'INPUT_TOO_LARGE');
    $r=$run($id,$data);
    $limit=ReportBudget::limit($id,$r);
    ReportBudget::assertFits($id,$r,str_repeat('x',$limit));
    reject32(fn()=>ReportBudget::assertFits($id,$r,str_repeat('x',$limit+1)),'REPORT_TOO_LARGE');
    if(isset($data['html'])){
        foreach(['',"\t ",null,42,"<p>\0</p>","\xff"] as $bad)
            reject32(fn()=>$run($id,['html'=>$bad]+$data));
        $small=$data;
        $small['html'].=str_repeat(' ',1048576-strlen(json_encode($small,JSON_THROW_ON_ERROR)));
        assert32($run($id,$small)['status']==='PARTIAL',"$name valid ceiling");
        $small['html'].=' ';
        reject32(fn()=>$run($id,$small),'INPUT_TOO_LARGE');
    }
    echo "PASS boundaries $name\n";
}
foreach(['competitor_analysis','content_gaps'] as $id){
    $data=['start'=>'2026-01-01','end'=>'2026-01-01','pages'=>[
        ['url'=>$ctx['url'],'keywords'=>['  PARTS ','77']],
        ['url'=>'https://a.example/','keywords'=>['parts','123','123','07','0','77']],
        ['url'=>'https://b.example/','keywords'=>['123','07']],
        ['url'=>'https://c.example/','keywords'=>['7']]
    ]];
    $r=$run($id,$data);
    $rows=$r['detail']['gap_evidence'];
    assert32($r['metrics']===['pages'=>4,'competitor_pages'=>3,'missing_terms'=>4],"$id distinct");
    assert32(array_column($rows,'keyword')===['07','123','0','7'],"$id lexical ties");
    assert32(array_column($rows,'competitor_coverage_percent')===[66.67,66.67,33.33,33.33],"$id coverage");
    assert32($rows[1]['evidence_urls']===['https://a.example/','https://b.example/'],"$id evidence");
    $data['pages']=array_slice($data['pages'],0,1);
    reject32(fn()=>$run($id,$data),'OWN_AND_COMPETITOR_EVIDENCE_REQUIRED');
    $data['pages'][]=['url'=>'https://other.example/','keywords'=>array_fill(0,500,'parts')];
    assert32($run($id,$data)['detail']['gap_evidence']===[],"$id no gaps");
    $data['pages'][1]['keywords'][]='q';
    reject32(fn()=>$run($id,$data),'INVALID_KEYWORDS');
    $data['pages'][1]['keywords']=[];
    for($i=2;$i<25;$i++)$data['pages'][]=['url'=>"https://other.example/$i",'keywords'=>[]];
    assert32($run($id,$data)['metrics']['competitor_pages']===24,"$id pages");
    $data['pages'][]=['url'=>'https://other.example/25','keywords'=>[]];
    reject32(fn()=>$run($id,$data));
    echo "PASS $id independent gap calculations and limits\n";
}
$lab=$cases['pagespeed/lab'];
foreach([[0,'poor'],[0.49,'poor'],[0.5,'needs_improvement'],[0.89,'needs_improvement'],[0.9,'good'],[1,'good']] as [$score,$band]){
    $lab['lighthouse_performance']=$score;
    assert32($run('pagespeed',$lab)['detail']['assessments']['lighthouse_performance']['band']===$band,'lab band');
}
foreach([-0.01,1.01] as $bad)reject32(fn()=>$run('pagespeed',['lighthouse_performance'=>$bad]+$lab));
reject32(fn()=>$run('pagespeed',$lab+['cls'=>[0]]),'PERFORMANCE_BRANCH_CONFLICT');
$field=['kind'=>'field_samples','observed_at'=>$lab['observed_at']];
reject32(fn()=>$run('pagespeed',$field),'NO_PERFORMANCE_SAMPLES');
foreach(['lcp_ms'=>[2500,4000],'inp_ms'=>[200,500],'cls'=>[0.1,0.25],'ttfb_ms'=>[800,1800],'fcp_ms'=>[1800,3000]] as $metric=>[$good,$poor]){
    foreach([[$good,'good'],[$poor,'needs_improvement'],[$poor+1,'poor']] as [$v,$band]){
        $a=$run('pagespeed',$field+[$metric=>[$v+1,0,$v,0]])['detail']['assessments'][$metric];
        assert32($a['p75']===$v&&$a['band']===$band&&$a['minimum']===0&&$a['maximum']===$v+1,$metric);
    }
    $top=$metric==='cls'?100:3600000;
    assert32($run('pagespeed',$field+[$metric=>array_fill(0,1000,$top)])['metrics'][$metric]===$top,$metric);
    foreach([[],[-1],[$top+1],array_fill(0,1001,1)] as $bad)reject32(fn()=>$run('pagespeed',$field+[$metric=>$bad]));
}
echo "PASS PageSpeed lab and field thresholds, p75 and limits\n";
