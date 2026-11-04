<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/opportunity_quality_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR);$n=0;$ledger=[];
function oqCheck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
foreach($fixture['cases'] as $name=>$case){
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run($case['service'],$case['input'],8,$lang);$d=$r['detail'];$suppressed=$case['suppressed'];
  oqCheck($d['data_quality']['recommendations_suppressed']===$suppressed,$name.' gate');
  oqCheck($d['data_quality']['independently_verified']===false&&$r['input_provenance']['independently_verified']===false,$name.' provenance');
  oqCheck($r['metrics']===['rows_checked'=>1,'opportunities'=>$suppressed?0:1],$name.' counts');
  oqCheck(count($r['recommendations'])===($suppressed?0:1),$name.' recommendations');
  oqCheck(count($d['suppressed_candidates'])===($suppressed?1:0),$name.' suppressed evidence');
  $candidate=($suppressed?$d['suppressed_candidates']:$d['opportunities'])[0];
  oqCheck($candidate['ctr_percent']===0.5&&$candidate['source_index']===0,$name.' independently expected ratio');
  $factor=$d['dataset_factor_observations'][$case['factor']];
  oqCheck($factor['status']===($suppressed?'NOT_MEASURED':'NEEDS_REVIEW'),$name.' factor not falsely cleared');
  oqCheck($factor['evidence']['candidate_count']===1&&count($factor['evidence']['candidates'])===1,$name.' factor raw evidence');
  oqCheck($factor['evidence']['data_quality']===$d['data_quality'],$name.' quality carried to factor');
  oqCheck($r['metric_provenance']['rows_checked']['period']['start']==='2026-10-01',$name.' period');
  oqCheck(count($r['limits'])===($suppressed?3:2),$name.' warnings');
  $saved=['id'=>614,'created_at'=>'2026-11-04 12:00:00','result'=>$r];$html=View::render($saved,$lang);
  if($suppressed)oqCheck(str_contains($html,htmlspecialchars($r['limits'][0],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$name.' warning HTML');
  if(str_ends_with($name,'_both'))file_put_contents(__DIR__.'/../verification/opportunity-quality-2026-11-04/pdf/'.$case['service'].'-'.$lang.'.pdf',Pdf::render($saved,$lang));
 }
 $again=Executor::run($case['service'],$case['input'],8);oqCheck($again['detail']['suppressed_candidates']===$d['suppressed_candidates'],$name.' repeat');$ledger[$name]='PASS';
}
foreach(['ctr_opportunities','ranking_opportunities'] as $service){
 foreach([['sampled'=>null],['complete'=>null],['sampled'=>1],['complete'=>'false'],[true],'bad'] as $context){$input=['_source_context'=>$context,'gsc_metrics'=>[['query'=>'audit','clicks'=>1,'impressions'=>200,'position'=>7]]];try{Executor::run($service,$input,8);throw new LogicException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){oqCheck($e->getMessage()==='INVALID_SOURCE_CONTEXT','strict boolean context');}}
 // Even no candidate is not evidence of absence in an incomplete dataset.
 $r=Executor::run($service,['_source_context'=>['complete'=>false],'gsc_metrics'=>[['query'=>'audit','clicks'=>1,'impressions'=>2,'position'=>1]]],8);oqCheck($r['detail']['dataset_factor_observations'][$service==='ctr_opportunities'?'P01':'P02']['status']==='NOT_MEASURED','no candidate not absence');
}
// The shared quality validator must preserve conversion-specific conflict handling.
$r=Executor::run('conversion_opportunities',['_source_context'=>['complete'=>true],'gsc'=>['clicks'=>1,'impressions'=>10],'ga4'=>['sessions'=>200,'conversions'=>0,'_source_context'=>['sampled'=>true]]],8);
oqCheck($r['recommendations']===[]&&count($r['detail']['suppressed_candidates'])===1,'conversion conflict regression');
file_put_contents(__DIR__.'/../verification/opportunity-quality-2026-11-04/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>$ledger,'full_acceptance'=>false],JSON_PRETTY_PRINT));echo "PASS $n opportunity quality assertions\n";
