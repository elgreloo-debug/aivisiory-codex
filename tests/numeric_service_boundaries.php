<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/View.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/backlinks_acceptance_20261104/numeric-services.json'),true,512,JSON_THROW_ON_ERROR);$checks=0;$ledger=[];$out=getenv('AIVISIORY_BACKLINKS_OUT')?:'';
if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')))throw new RuntimeException('INVALID_OUTPUT');
function numericBoundaryCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
foreach($fixture['cases'] as $name=>$case){
 if(isset($case['error'])){try{Executor::run($case['service'],$case['input'],8);throw new LogicException('invalid accepted '.$name);}catch(InvalidArgumentException $e){numericBoundaryCheck($e->getMessage()===$case['error'],$name.' error');}$ledger[$name]=['status'=>'PASS','expected_error'=>$case['error']];continue;}
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run($case['service'],$case['input'],8,$lang);
  foreach($case['expected'] as $path=>$expected){$v=$r;foreach(explode('.',$path) as $key){numericBoundaryCheck(is_array($v)&&array_key_exists($key,$v),$name.' path '.$path);$v=$v[$key];}numericBoundaryCheck($v===$expected,$name.' '.$path);}
  if(str_starts_with($name,'lab_'))numericBoundaryCheck($r['detail']['dataset_factor_observations']['C01']['status']==='NOT_MEASURED',$name.' lab does not imply field');
  $saved=['id'=>511,'created_at'=>'2026-11-04 12:00:00','result'=>$r];numericBoundaryCheck(str_contains(View::render($saved,$lang),$case['service']),$name.' UI');
  foreach($r['recommendations'] as $rec)numericBoundaryCheck(($rec['verification_method']??'')!==''&&is_array($rec['evidence']??null),$name.' evidence-bound recommendation');
  if($out!==''&&in_array($name,['lcp_ms_needs_improvement','lab_half','fractional_overflow','rank_same_url_twice'],true)){$dir=dirname(__DIR__).'/'.$out.'/pdf';if(!is_dir($dir))mkdir($dir,0775,true);file_put_contents($dir.'/'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));}
 }
 $again=Executor::run($case['service'],$case['input'],8);numericBoundaryCheck($again['metrics']===$r['metrics'],$name.' repeat metrics');$ledger[$name]=['status'=>'PASS','expected'=>$case['expected']];
}
foreach([NAN,INF,-INF] as $bad){try{Executor::run('pagespeed',['observed_at'=>'2026-11-01T12:00:00Z','kind'=>'field_samples','lcp_ms'=>[$bad]],8);throw new LogicException('nonfinite accepted');}catch(InvalidArgumentException $e){numericBoundaryCheck($e->getMessage()==='INVALID_METRIC','nonfinite rejected before JSON encoding');}}
if($out!=='')file_put_contents(dirname(__DIR__).'/'.$out.'/numeric-boundaries.json',json_encode(['checks'=>$checks,'cases'=>$ledger,'fully_accepted'=>false,'scope'=>'Supplied PageSpeed/mobile/rank snapshot boundaries only; no real provider/browser collection'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo "PASS $checks numeric service assertions across".count($ledger)." cases\n";
