<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportComparison.php';
use AIVisiory\ServiceWorkbench\{Executor,Analytics,ReportComparison};
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/attribution_mentions_20261104/cases.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
$base=$fixture['linear']['input'];$n=0;
function signedCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
// Authored integer expectations, independent of the allocator implementation.
$linear=[101=>[34,34,33],-101=>[-34,-34,-33],2=>[1,1,0],-2=>[-1,-1,0],1=>[1,0,0],-1=>[-1,0,0],0=>[0,0,0],1000000000000=>[333333333334,333333333333,333333333333],-1000000000000=>[-333333333334,-333333333333,-333333333333]];
foreach(['first_touch','last_touch','linear'] as $model)foreach($linear as $amount=>$expected)foreach(['en','ru','uk'] as $lang){
 $data=$base;$data['model']=$model;$data['orders'][0]['revenue_cents']=$amount;
 $r=Executor::run('revenue_attribution',$data,8,$lang);$alloc=array_column($r['detail']['allocations'],'revenue_cents','channel');
 $want=$model==='linear'?array_combine(['a','b','c'],$expected):[$model==='first_touch'?'a':'c'=>$amount];
 signedCheck($alloc===$want,$model.' exact allocation '.$amount);
 signedCheck($r['metrics']===['orders'=>1,'revenue_cents'=>$amount]&&array_sum($alloc)===$amount,'signed conservation');
 signedCheck($r['version']===Analytics::ATTRIBUTION_VERSION&&strlen($r['version'])<=40,'isolated storage-safe method version');
 signedCheck($r['billing_status']==='NOT_BILLABLE','supplied correction never charges/refunds');
 $data['orders'][0]['touchpoints']=array_reverse($data['orders'][0]['touchpoints']);
 signedCheck(Executor::run('revenue_attribution',$data,8,$lang)['detail']['allocations']===$r['detail']['allocations'],'permutation invariant');
}
foreach(['first_touch','last_touch','linear'] as $model){
 $data=$base;$data['model']=$model;$correction=$data['orders'][0];$correction['id']='adjustment';$correction['revenue_cents']=-101;$data['orders'][]=$correction;
 $r=Executor::run('revenue_attribution',$data,8);signedCheck($r['metrics']===['orders'=>2,'revenue_cents'=>0],'sale andcorrection total');
 foreach($r['detail']['allocations'] as $allocation)signedCheck($allocation['revenue_cents']===0,'matching allocations cancel exactly');
}
foreach([-1000000000001,1000000000001,-1.5,'-1'] as $invalid){
 $data=$base;$data['orders'][0]['revenue_cents']=$invalid;
 try{Executor::run('revenue_attribution',$data,8);throw new LogicException('invalid money accepted');}catch(InvalidArgumentException $e){signedCheck($e->getMessage()==='INVALID_INTEGER','amount type/range rejected');}
}
// Preserve all original, independently authored positive allocation expectations.
foreach($fixture as $case)if($case['service']==='revenue_attribution'){
 if(isset($case['error'])){try{Executor::run('revenue_attribution',$case['input'],8);throw new LogicException('legacy invalid accepted');}catch(InvalidArgumentException $e){signedCheck($e->getMessage()===$case['error'],'legacy invalid oracle');}continue;}
 $r=Executor::run('revenue_attribution',$case['input'],8);
 signedCheck($r['metrics']===$case['expected_metrics'],'legacy positive metric oracle');
 if(isset($case['expected_allocations']))signedCheck(array_column($r['detail']['allocations'],'revenue_cents','channel')===$case['expected_allocations'],'legacy positive allocation oracle');
}
$r=Executor::run('revenue_attribution',$base,8);$old=$r;$old['version']=Executor::VERSION;
signedCheck(ReportComparison::compare($old,$r)['reason']==='IDENTITY_MISMATCH','old andsigned methods not silently mixed');
signedCheck(ReportComparison::compare($r,$r)['status']==='COMPARABLE','same new method compares');
signedCheck(Executor::version('ga4')===Executor::VERSION&&Executor::version('gsc')===Executor::VERSION,'other analytics service versions unchanged');
echo "PASS $n signed attribution,old-positive andmethod-version assertions\n";
