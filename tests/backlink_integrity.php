<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_patterns.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportBudget,ReportComparison,Pdf};

function largeBacklinks():array{
    $d=historyCases()['changed'][0];
    $d['rows']=[];
    for($i=0;$i<1000;$i++)$d['rows'][]=['source_url'=>"https://h$i.example/a",
        'target_url'=>$d['target_url'],'anchor'=>str_repeat('a',497).sprintf('%03d',$i)];
    return $d;
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
$run=static fn($d)=>Executor::run('backlinks',$d,1);
$d=historyCases()['changed'][0];
$before=$run($d);
array_pop($d['rows']);
$d['observed_at']='2026-10-04T12:00:00Z';
$after=$run($d);
verifyLink(ReportComparison::compare($before,$after)['status']==='COMPARABLE','same target');
$deny=static function($x,$y){
    $c=ReportComparison::compare($x,$y);
    verifyLink($c['status']==='INCOMPARABLE'&&$c['changes']===[],'false change');
};
foreach(['large.example'=>'other.example','news-index'=>'other-index'] as $a=>$b){
    $other=json_decode(str_replace($a,$b,json_encode($d,JSON_THROW_ON_ERROR)),true,64,JSON_THROW_ON_ERROR);
    $deny($before,$run($other));
}
$legacy=$before;unset($legacy['detail']['backlink_scope']);
$deny($legacy,$legacy);
foreach([['complete'=>false],['scope'=>'other'],['sampled'=>1]] as $bad){
    try{$run($bad+$d);throw new LogicException('conflicting or invalid metadata');}
    catch(InvalidArgumentException $e){verifyLink($e->getMessage()==='INVALID_SOURCE_CONTEXT','rejection reason');}
}
foreach([['sampled'=>true],['_source_context'=>['sampled'=>true]],['_source_context'=>['complete'=>false]]] as $partial){
    $r=$run($partial+$d);$deny($r,$r);
    $checks=array_column($r['checks'],'status','code');
    foreach(['F06','F07','F08'] as $id)verifyLink($checks[$id]==='NOT_MEASURED',"partial $id");
}
$empty=$run(['rows'=>[]]+$d);
verifyLink($empty['metrics']===$empty['detail']['metrics']&&$empty['metrics']['backlinks']===null,'contradictory zero');
$large=$run(largeBacklinks());
$json=json_encode($large,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
verifyLink(strlen($json)>ReportBudget::DEFAULT_BYTES,'must exercise storage expansion');
ReportBudget::assertFits('backlinks',$large,$json);
$max=ReportBudget::limit('backlinks',$large);
verifyLink($max===4194304,'storage cap');
ReportBudget::assertFits('backlinks',$large,str_repeat('x',$max));
try{ReportBudget::assertFits('backlinks',$large,str_repeat('x',$max+1));throw new LogicException('overflow');}
catch(InvalidArgumentException $e){verifyLink($e->getMessage()==='REPORT_TOO_LARGE','cap');}
foreach([['version'=>'legacy'],['source'=>'USER_IMPORTED_AI'],['service'=>'ga4'],['detail'=>['provider_execution'=>[]]]] as $override)
    verifyLink(ReportBudget::limit('backlinks',$override+$large)===524288,'other scope');
verifyLink(ReportBudget::limit('backlinks',$large,true)===524288,'provider cap');
echo "PASS backlink target and scope identity, partial coverage, empty snapshot and bounded local storage\n";
