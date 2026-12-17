<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Executor,RecommendationPolicy};
$n=0;
function speedCheck(bool $ok,string $reason):void{global $n;if(!$ok)throw new LogicException($reason);$n++;}
function speedRun(array $data):array{
 return Executor::run('pagespeed',$data+['observed_at'=>'2026-11-01T12:00:00Z'],1);
}
function speedReject(array $data):void{
 try{speedRun($data);throw new LogicException('Invalid input accepted');}
 catch(InvalidArgumentException $e){speedCheck($e->getMessage()!=='','Missing error');}
}
foreach(['C01'=>['lcp_ms',2500,4000,3600000],'C02'=>['inp_ms',200,500,3600000],
 'C03'=>['cls',0.1,0.25,100],'C04'=>['ttfb_ms',800,1800,3600000],'C05'=>['fcp_ms',1800,3000,3600000]] as $id=>[$key,$low,$high,$max]){
 $input=static fn($values)=>['kind'=>'field_samples',$key=>$values];
 foreach([[[0],0,'good'],[[$low],$low,'good'],[[$high,0,$low,$high],$high,'needs_improvement'],
  [[$high+0.001],$high+0.001,'poor'],[[$max],$max,'poor'],[[4,1,3,5,2],4,$key==='cls'?'poor':'good'],
  [array_reverse(range(1,1000)),750,in_array($key,['cls','inp_ms'],true)?'poor':'good']] as [$values,$expected,$band]){
  if($key==='cls'&&count($values)===1000){$values=array_merge(array_fill(0,250,1),array_fill(0,750,0));$expected=0;$band='good';}
  $r=speedRun($input($values));$c=array_column($r['checks'],null,'code')[$id];$e=$c['evidence'];$a=$e['assessment'];
  speedCheck($c['status']==='OBSERVED'&&$e[$key]===$expected&&$a['p75']===$expected&&$a['band']===$band,$id.' p75');
  speedCheck($a['minimum']===min($values)&&$a['maximum']===max($values)&&$a['sample_count']===count($values),$id.' range');
  speedCheck(array_column($r['recommendations'],'factor')===($band==='good'?[]:[[$id]]),$id.' advice');
 }
 foreach([[],null,[null],['1'],[-1],[$max+1],[false],['x'=>1],array_fill(0,1001,0)] as $bad)speedReject($input($bad));
 speedReject($input([1])+['lighthouse_performance'=>1]);
 speedReject(['kind'=>'lab','lighthouse_performance'=>1,$key=>[1]]);
}
foreach([[0,'poor'],[0.499,'poor'],[0.5,'needs_improvement'],[0.899,'needs_improvement'],[0.9,'good'],[1,'good']] as [$v,$band]){
 $r=speedRun(['kind'=>'lab','lighthouse_performance'=>$v]);$e=array_column($r['checks'],null,'code')['C06']['evidence'];
 speedCheck($e['lighthouse_performance']===$v&&$e['assessment']['band']===$band,'C06 band');
 speedCheck(array_column($r['recommendations'],'factor')===($band==='good'?[]:[['C06']]),'C06 advice');
}
foreach([null,'0',false,-0.01,1.01,[]] as $bad)speedReject(['kind'=>'lab','lighthouse_performance'=>$bad]);
foreach([['kind'=>'field_samples'],['kind'=>'lab'],['kind'=>'invalid'],['kind'=>'lab','lighthouse_performance'=>1,'observed_at'=>'2026-02-30T00:00:00Z']] as $bad)speedReject($bad);
try{RecommendationPolicy::signal('pagespeed','POOR_CWV',['metric'=>'unknown'],'USER_IMPORTED_DATA','2026-11-01T12:00:00Z');throw new LogicException('Unknown metric misattributed');}
catch(InvalidArgumentException $e){speedCheck($e->getMessage()==='INVALID_PERFORMANCE_METRIC','Unknown metric');}
echo json_encode(['status'=>'PASS','checks'=>$n],JSON_THROW_ON_ERROR).PHP_EOL;
