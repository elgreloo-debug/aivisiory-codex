<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$n=0;$cases=[];
function qualityCheck(bool $ok,string $label):void {global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$base=['start'=>'2026-10-01','end'=>'2026-10-31','gsc'=>['clicks'=>20,'impressions'=>100],'ga4'=>['sessions'=>200,'conversions'=>0,'converted_sessions'=>0]];
foreach(['dataset','gsc','ga4'] as $source)foreach(['incomplete'=>['complete'=>false],'sampled'=>['sampled'=>true],'both'=>['complete'=>false,'sampled'=>true],'declared_complete'=>['complete'=>true,'sampled'=>false],'unknown'=>[]] as $name=>$context){
 $input=$base;if($source==='dataset')$input['_source_context']=$context;else $input[$source]['_source_context']=$context;
 $suppressed=in_array($name,['incomplete','sampled','both'],true);$case=$source.'_'.$name;
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run('conversion_opportunities',$input,8,$lang);$q=$r['detail']['data_quality'];
  qualityCheck($q['recommendations_suppressed']===$suppressed,$case.' suppressed');
  qualityCheck($q['independently_verified']===false&&$r['input_provenance']['independently_verified']===false,$case.' no verification promotion');
  qualityCheck($r['metrics']['ga4_sessions']===200.0&&$r['metrics']['ga4_conversions']===0.0,$case.' raw metrics retained');
  qualityCheck(count($r['recommendations'])===($suppressed?0:1),$case.' recommendation gate');
  qualityCheck(count($r['detail']['suppressed_candidates'])===($suppressed?1:0),$case.' candidates retained');
  qualityCheck(count($r['limits'])===($suppressed?3:2),$case.' warning');
  $saved=['id'=>612,'created_at'=>'2026-11-04 12:00:00','result'=>json_decode(json_encode($r,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR)];
  $html=View::render($saved,$lang);if($suppressed)qualityCheck(str_contains($html,htmlspecialchars($r['limits'][0],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$case.' localized UI warning');
  if($source==='dataset'&&$name==='both')file_put_contents(__DIR__.'/../verification/conversion-quality-2026-11-04/pdf/quality-'.$lang.'.pdf',Pdf::render($saved,$lang));
 }
 $again=Executor::run('conversion_opportunities',$input,8);
 qualityCheck($again['detail']['data_quality']===$r['detail']['data_quality'],$case.' repeat');$cases[$case]='PASS';
}
// Root declaration cannot override an explicit limitation in either nested source.
$input=$base;$input['_source_context']=['complete'=>true,'sampled'=>false];$input['ga4']['_source_context']=['sampled'=>true];
$r=Executor::run('conversion_opportunities',$input,8);qualityCheck($r['recommendations']===[],'conflicting declarations remain suppressed');
// A nonzero low event ratio also loses its recommendation, while evidence stays available.
$input['ga4']['conversions']=0.5;$r=Executor::run('conversion_opportunities',$input,8);qualityCheck($r['metrics']['conversion_rate_percent']===0.25,'fractional descriptive ratio');qualityCheck($r['detail']['suppressed_candidates'][0]['code']==='LOW_RECORDED_CONVERSION_RATE','low candidate retained');qualityCheck($r['recommendations']===[],'low recommendation suppressed');
foreach(['dataset','gsc','ga4'] as $source)foreach([['complete'=>null],['complete'=>'false'],['sampled'=>1],['sampled'=>null],'bad',[true]] as $context){$input=$base;if($source==='dataset')$input['_source_context']=$context;else $input[$source]['_source_context']=$context;try{Executor::run('conversion_opportunities',$input,8);throw new LogicException('INVALID_CONTEXT_ACCEPTED');}catch(InvalidArgumentException $e){qualityCheck($e->getMessage()==='INVALID_SOURCE_CONTEXT','context rejected');}}
$r=Executor::run('conversion_opportunities',$base,8);qualityCheck($r['detail']['data_quality']['declared_contexts']===[],'absent remains unknown');qualityCheck(count($r['recommendations'])===1,'legacy bounded heuristic preserved');
file_put_contents(__DIR__.'/../verification/conversion-quality-2026-11-04/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>$cases,'locales'=>['en','ru','uk'],'full_acceptance'=>false,'scope'=>'Declared quality gate, raw metrics, repeatability, JSON roundtrip and server HTML/PDF render; no database/browser/provider verification'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo "PASS $n source quality assertions\n";
