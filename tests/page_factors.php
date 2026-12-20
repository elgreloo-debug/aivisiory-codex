<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/support/PageFactorCases.php';
use AIVisiory\ServiceWorkbench\{Executor,PageFactors};

$checks=0;
function expectPage(mixed $actual,mixed $expected,string $label):void{
    global $checks;
    if($actual!==$expected)throw new RuntimeException($label.' '.json_encode([$actual,$expected]));
    $checks++;
}
function rejectPage(callable $fn):void{
    global $checks;
    try{$fn();}catch(InvalidArgumentException){$checks++;return;}
    throw new RuntimeException('Invalid input accepted');
}
$url='https://example.org/page';
$run=fn($s,$d)=>Executor::run($s,$d,1,'en',['url'=>$url]);
$rows=fn($s,$d)=>array_column($run($s,$d)['checks'],null,'code');
$value=fn($s,$d,$id)=>$rows($s,$d)[$id]['evidence']['value'];
$cases=pageFactorCases();
foreach($cases as $s=>$d){
    $r=$run($s,$d);
    expectPage($r['url'],$url,'saved page');
    expectPage($r['version'],PageFactors::VERSION,'version');
    rejectPage(fn()=>Executor::run($s,$d,1));
    rejectPage(fn()=>Executor::run($s,$d,1,'en',['url'=>'https://example.org/other']));
    $legacy=$d;unset($legacy['factor_context']);
    expectPage(isset($rows($s,$legacy)['O16']),false,'legacy');
    foreach([0,1,3] as $n){
        $input=$d;$input['factor_context']['expected_rows']=$n;
        expectPage($value($s,$input,'O16'),$n-1,'signed difference');
    }
    foreach([-1,0,60,61] as $age){
        $time=gmdate('Y-m-d\TH:i:s\Z',strtotime($d['factor_context']['captured_at'])+$age);
        $input=$d;$input['factor_context']['max_age_seconds']=60;
        $proof=PageFactors::build($s,$input,$r['detail'],$url,$time,'en');
        expectPage($proof[0]['evidence']['value'],$age>=0&&$age<=60,'UTC boundary');
    }
    foreach([['expected_rows'=>-1],['max_age_seconds'=>'99'],['captured_at'=>'bad'],['unknown'=>true]] as $extra){
        $bad=$d;$bad['factor_context']=$extra+$bad['factor_context'];
        rejectPage(fn()=>$run($s,$bad));
    }
}
$ga=$cases['ga4'];
foreach([[0,0,null],[0,200,0.0],[8,200,4.0],[10,10000,0.1],[15,300,5.0],[null,300,null]] as [$converted,$sessions,$rate]){
    $g=$ga;
    $g['rows'][0]=['sessions'=>$sessions,'converted_sessions'=>$converted,'conversions'=>33]+$g['rows'][0];
    foreach(['P03','H20','H26'] as $id)expectPage($value('ga4',$g,$id),$rate,$id);
    expectPage($value('ga4',$g,'O18'),$converted,'converted');
}
unset($g['rows'][0]['converted_sessions']);
expectPage($value('ga4',$g,'O18'),null,'unknown');
foreach([['goal'=>'purchase'],['landing'=>false],['expected_rows'=>2]] as $override){
    $g=$ga;$g['factor_context']=$override+$g['factor_context'];
    expectPage($value('ga4',$g,isset($override['landing'])?'H20':'H26'),null,'scope');
}
$g=$ga;$g['rows'][]=['channel'=>'direct','sessions'=>100,'converted_sessions'=>30,'conversions'=>30]+$ga['rows'][0];
$g["factor_context"]["expected_rows"]=2;
expectPage($value('ga4',$g,'P03'),10.0,'weighted sessions');
$g['_source_context']=['sampled'=>true];
expectPage($value('ga4',$g,'P03'),null,'sampled');
$g=$ga;$g['rows'][0]['converted_sessions']=201;
rejectPage(fn()=>$run('ga4',$g));
$gs=$cases['gsc'];
foreach([[4,100,4,false,4.0],[20,100,4,false,4.0],[21,100,4,true,null],[11,100,5,true,null],
    [10,100,5,false,null],[30,100,9,true,null],[31,100,9,false,null],[12,99,0,null,null],[null,0,0,null,null],
    [6,10000,5,false,0.05]] as [$pos,$n,$clicks,$rank,$ctr]){
    $g=$gs;
    $g['rows'][0]=['clicks'=>$clicks,'impressions'=>$n,'position'=>$pos]+$g['rows'][0];
    $g['factor_context']['baseline']['rows'][0]['position']=$pos??5;
    expectPage($value('gsc',$g,'J19'),$rank,'rank');
    expectPage($value('gsc',$g,'K18'),$ctr,'snippet');
}
foreach([false,true] as $after){
    $g=pageFactorCases($after)['gsc'];
    expectPage($value('gsc',$g,'K15'),$after?-4.0:1.0,'CTR');
    expectPage($value('gsc',$g,'K16'),$after?2.0:1.0,'position');
}
$g=$gs;$g['rows'][0]['position']=3;$g['factor_context']['baseline']['rows'][0]['position']=8;
expectPage($value('gsc',$g,'K16'),-5.0,'improvement');
foreach(['property','timezone','filters','complete','sampled','query','country','device','gap','zero','absent'] as $case){
    $g=$gs;
    $b=&$g['factor_context']['baseline'];
    if($case==='absent')unset($g['factor_context']['baseline']);
    elseif($case==='gap')$b['start']=$b['end']=$b['rows'][0]['date']='2025-12-30';
    elseif($case==='zero')$b['rows'][0]=['clicks'=>0,'impressions'=>0,'position'=>null]+$b['rows'][0];
    elseif(in_array($case,['query','device','country'],true))$b['rows'][0][$case]='other';
    else $b['_source_context'][$case]=match($case){'timezone'=>'UTC','filters'=>['other'],'sampled'=>true,'complete'=>false,default=>'other'};
    unset($b);
    foreach(['K15','K16','K18'] as $id)expectPage($value('gsc',$g,$id),null,$case);
}
$g=$gs;$g['factor_context']['baseline']['rows'][0]['url']='https://other.test/';
rejectPage(fn()=>$run('gsc',$g));
$bl=$cases['backlinks'];
expectPage($value('backlinks',$bl,'O05'),true,'target');
expectPage($value('backlinks',$bl,'J13'),1,'same host');
expectPage($value('backlinks',pageFactorCases(true)['backlinks'],'J13'),2,'distinct hosts');
$bad=$bl;$bad['rows'][0]['target_url']='https://other.test/';
rejectPage(fn()=>$run('backlinks',$bad));
$bad=$bl;$bad['factor_context']['competitor']['rows'][0]['target_url']=$url;
rejectPage(fn()=>$run('backlinks',$bad));
$bad=$bl;$bad['factor_context']['competitor']['observed_at']='2026-01-01T00:00:00Z';
expectPage($value('backlinks',$bad,'J13'),null,'different capture');
require_once __DIR__.'/support/ServiceCases32.php';
foreach(['ga4','gsc'] as $s){
    $native=cases32()[$s.'/native_envelope'];
    $native['factor_context']=['expected_rows'=>1];
    $result=Executor::run($s,$native,1,'en',['url'=>'https://example.org/a']);
    $e=array_column($result['checks'],null,'code');
    expectPage($e['O16']['evidence']['value'],0,'native total');
    if($s==='ga4')expectPage($e['O18']['evidence']['value'],null,'events are not sessions');
    rejectPage(fn()=>$run($s,$native));
    $native['rows']=[];
    rejectPage(fn()=>$run($s,$native));
}
echo "PASS $checks page factor checks\n";
