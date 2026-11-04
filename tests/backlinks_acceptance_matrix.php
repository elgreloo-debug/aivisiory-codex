<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,ReportComparison,Csv};
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/backlinks_acceptance_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR);$checks=0;$rows=[];$out=getenv('AIVISIORY_BACKLINKS_OUT')?:'';
if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')))throw new RuntimeException('INVALID_OUTPUT');
function backlinkCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
foreach($fixture['cases'] as $name=>$case){
 $start=microtime(true);
 if(isset($case['error'])){try{Executor::run('backlinks',$case['input'],8);throw new LogicException('invalid accepted '.$name);}catch(InvalidArgumentException $e){backlinkCheck($e->getMessage()===$case['error'],$name.' exact error');}$rows[$name]=['status'=>'PASS','expected_error'=>$case['error']];continue;}
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run('backlinks',$case['input'],8,$lang);
  foreach($case['expected'] as $metric=>$value)backlinkCheck($r['metrics'][$metric]===$value,$name.' '.$metric.' '.$lang);
  if($case['input']['rows']){
   $m=$r['metrics'];backlinkCheck($m['follow_links']+$m['nofollow_links']+$m['unknown_relation_links']===$m['backlinks'],$name.' relation conservation');
   backlinkCheck($m['empty_anchor_links']+$m['unknown_anchor_links']<=$m['backlinks'],$name.' empty and unknown anchors disjoint');
   $f=$r['detail']['dataset_factor_observations'];backlinkCheck($f['F01']['evidence']['unknown_relation_links']===$m['unknown_relation_links'],$name.' F01 evidence');
   if(in_array($name,['missing_anchor','null_anchor'],true))backlinkCheck($f['F05']['status']==='NOT_MEASURED'&&$f['F05']['evidence']['anchor_counts']===[],$name.' unknown text is not an empty-anchor observation');
   if($name==='mixed_anchors')backlinkCheck($f['F05']['evidence']['anchor_counts']===[''=>1,'atlas'=>2]&&$f['F05']['evidence']['unknown_anchor_links']===2,'independent anchor distribution');
   if($name==='unicode_whitespace_anchor')backlinkCheck($r['detail']['links'][0]['anchor']==='','Unicode whitespace normalized');
   if(in_array($name,['missing_relation','null_relation'],true))backlinkCheck($r['detail']['links'][0]['nofollow']===null,'unknown relation retained as null');
  }else backlinkCheck($r['status']==='NEEDS_DATA','empty input not global zero');
  $saved=['id'=>501,'created_at'=>'2026-11-04 12:00:00','result'=>$r];$html=View::render($saved,$lang);
  backlinkCheck(!str_contains($html,'<script>alert(1)</script>'),$name.' escaped anchor');
  $csv=Csv::render($saved);
  if(in_array($name,['missing_anchor','null_anchor'],true))backlinkCheck(str_contains($csv,'result.detail.links.0.anchor_status,UNKNOWN'),$name.' CSV unknown anchor is explicit');
  if($name==='empty_anchor')backlinkCheck(str_contains($csv,'result.detail.links.0.anchor_status,EMPTY'),'CSV explicit empty differs from unknown');
  if(in_array($name,['missing_relation','null_relation'],true))backlinkCheck(str_contains($csv,'result.detail.links.0.relation_status,UNKNOWN'),'CSV unknown relation retained');
  if($name==='formula_anchor')backlinkCheck(str_contains($csv,"'=1+1"),'CSV formula-safe anchor');

  if($case['input']['rows']){backlinkCheck(str_contains($html,match($lang){'ru'=>'Ссылки с неизвестным типом','uk'=>'Посилання з невідомим типом',default=>'Unknown relation links'}),$name.' localized unknown metric');}
  if($out!==''&&in_array($name,['mixed_relations','mixed_anchors','missing_anchor','unicode_whitespace_anchor','empty_rows'],true)){$dir=dirname(__DIR__).'/'.$out.'/pdf';if(!is_dir($dir))mkdir($dir,0775,true);file_put_contents($dir.'/'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));}
 }
 $a=Executor::run('backlinks',$case['input'],8);$b=Executor::run('backlinks',$case['input'],8);backlinkCheck($a['metrics']===$b['metrics'],$name.' deterministic repeat');
 $rows[$name]=['status'=>'PASS','expected'=>$case['expected'],'elapsed_seconds'=>round(microtime(true)-$start,3)];
}
$current=Executor::run('backlinks',$fixture['cases']['mixed_relations']['input'],8);$old=$current;$old['version']='service-workbench-20261103-metadata';backlinkCheck(ReportComparison::compare($old,$current)['status']==='INCOMPARABLE','old implicit-follow method cannot compare to new explicit-only method');
if($out!=='')file_put_contents(dirname(__DIR__).'/'.$out.'/backlinks-matrix.json',json_encode(['checks'=>$checks,'cases'=>$rows,'scope'=>'Independent supplied-data backlink contracts; no provider/authority/toxicity certification','fully_accepted'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo "PASS $checks backlink assertions across".count($rows)." cases\n";
