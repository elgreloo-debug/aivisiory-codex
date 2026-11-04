<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/analytics_acceptance_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR);$n=0;$ledger=[];
function analyticsCheck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
foreach($fixture['cases'] as $name=>$case){
 if(isset($case['error'])){try{Executor::run($case['service'],$case['input'],8);throw new LogicException('INVALID_ACCEPTED '.$name);}catch(InvalidArgumentException $e){analyticsCheck($e->getMessage()===$case['error'],$name.' expected '.$case['error'].' got '.$e->getMessage());}$ledger[$name]=['status'=>'PASS','expected_error'=>$case['error']];continue;}
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run($case['service'],$case['input'],8,$lang);
  foreach($case['expected'] as $path=>$expected){$value=$r;foreach(explode('.',$path) as $key){analyticsCheck(is_array($value)&&array_key_exists($key,$value),$name.' path '.$path);$value=$value[$key];}analyticsCheck(is_numeric($expected)&&is_numeric($value)?(float)$value===(float)$expected:$value===$expected,$name.' '.$path);}
  foreach($r['metric_provenance'] as $key=>$metric){analyticsCheck($metric['period']['start']==='2026-10-01'&&$metric['period']['end']==='2026-10-31',$name.' period');analyticsCheck($metric['value']===$r['metrics'][$key],$name.' provenance matches value');}
  analyticsCheck($r['input_provenance']['independently_verified']===false,$name.' provenance unverified');
  if($case['service']==='ga4')analyticsCheck($r['metric_provenance']['revenue_cents']['currency']==='USD'&&$r['metric_provenance']['revenue_cents']['unit']==='minor_currency_units',$name.' money unit');
  $saved=['id'=>615,'created_at'=>'2026-11-04 12:00:00','result'=>$r];analyticsCheck(str_contains(View::render($saved,$lang),'2026-10-01 - 2026-10-31'),$name.' HTML period');
  if($case['pdf']??false)file_put_contents(__DIR__.'/../verification/analytics-acceptance-2026-11-04/pdf/'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));
 }
 $again=Executor::run($case['service'],$case['input'],8);analyticsCheck($again['metrics']===$r['metrics'],$name.' repeat metrics');$ledger[$name]=['status'=>'PASS','expected'=>$case['expected']];
}
foreach(['gsc','ga4'] as $service){$input=$fixture['cases'][$service==='gsc'?'gsc_weighted':'ga4_fractional_signed']['input'];foreach([NAN,INF,-INF] as $value){$input['rows'][0][$service==='gsc'?'position':'conversions']=$value;try{Executor::run($service,$input,8);throw new LogicException('NONFINITE_ACCEPTED');}catch(InvalidArgumentException $e){analyticsCheck($e->getMessage()==='INVALID_METRIC','nonfinite blocked before encoding');}}}
file_put_contents(__DIR__.'/../verification/analytics-acceptance-2026-11-04/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>$ledger,'fully_accepted_services'=>0,'fully_accepted_factors'=>0,'scope'=>'Independent supplied analytics matrix; no source authentication or full certification'],JSON_PRETTY_PRINT));echo "PASS $n analytics assertions across ".count($ledger)." cases\n";
