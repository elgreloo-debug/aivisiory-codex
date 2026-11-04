<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/semantic_acceptance_20261103/services.json'),true,512,JSON_THROW_ON_ERROR);
$checks=0;$ledger=[];
function semanticAssert(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
function semanticPath(array $value,string $path):mixed {
 foreach(explode('.',$path) as $key){
  if(str_starts_with($key,'@')){$found=null;foreach($value as $row)if(($row['code']??null)===substr($key,1)){$found=$row;break;}if($found===null)throw new RuntimeException('MISSING_CHECK '.$key);$value=$found;}
  else{if(!is_array($value)||!array_key_exists($key,$value))throw new RuntimeException('MISSING_EXPECTED_PATH '.$path);$value=$value[$key];}
 }
 return $value;
}
function semanticExpected(array $actual,array $paths,string $prefix):void {foreach($paths as $path=>$expected){$value=semanticPath($actual,$path);semanticAssert(is_numeric($expected)&&is_numeric($value)?abs((float)$expected-(float)$value)<1e-10:$value===$expected,$prefix.' '.$path);}}
$baseline=Executor::run('page_seo',['html'=>$fixture['html_baseline']],71,'en',['url'=>$fixture['url']]);
$context=['url'=>$fixture['url'],'records'=>[['id'=>91,'service_id'=>'page_seo','source'=>'USER_SUPPLIED_HTML','state'=>'PARTIAL','created_at'=>'2026-11-03 12:00:00','issues'=>0]],'report'=>['id'=>91,'created_at'=>'2026-11-03 12:00:00','result'=>$baseline]];
$registry=array_column(json_decode(file_get_contents(__DIR__.'/../config/services.json'),true),'id');$expected=array_keys($fixture['cases']);sort($registry);sort($expected);semanticAssert($registry===$expected&&count($expected)===35,'all35 services independently represented');
$out=getenv('AIVISIORY_SEMANTIC_OUT')?:'';if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')))throw new RuntimeException('INVALID_OUTPUT');
foreach($fixture['cases'] as $id=>$case){
 $start=microtime(true);
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run($id,$case['input'],71,$lang,$context);semanticExpected($r,$case['expected_paths'],$id.' '.$lang);
  $saved=['id'=>91,'created_at'=>'2026-11-03 12:00:00','result'=>$r];$html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);
  semanticAssert(str_contains($html,htmlspecialchars($id,ENT_QUOTES,'UTF-8')),$id.' UI '.$lang);
  semanticAssert(str_contains($pdf,'/StructTreeRoot')&&str_contains($pdf,'/ToUnicode'),$id.' PDF structure '.$lang);
  semanticAssert($r['input_provenance']['independently_verified']===false&&$r['billing_status']==='NOT_BILLABLE',$id.' honest scope '.$lang);
  foreach($r['recommendations'] as $rec)semanticAssert(is_array($rec['evidence']??null)&&$rec['project_id']===71&&($rec['verification_method']??'')!==''&&($rec['recommendation_id']??'')!=='',$id.' evidence-backed recommendation');
  if($out!==''){$dir=dirname(__DIR__).'/'.$out.'/services-pdf';if(!is_dir($dir))mkdir($dir,0775,true);file_put_contents($dir.'/'.$id.'-'.$lang.'.pdf',$pdf);}
 }
 $r=Executor::run($id,$case['counterexample_input'],71,'en',array_replace($context,$case['counterexample_context']??[]));semanticExpected($r,$case['counterexample_expected_paths'],$id.' counterexample');
 $empty=Executor::run($id,[],71,'en',$context);semanticAssert($id==='history'?$empty['metrics']['records']===1:in_array($empty['status'],['NEEDS_DATA','NEEDS_CONNECTION'],true),$id.' empty is not fabricated success');
 $a=Executor::run($id,$case['input'],71,'en',$context);$b=Executor::run($id,$case['input'],71,'en',$context);semanticAssert($a['metrics']===$b['metrics'],$id.' deterministic reanalysis');
 try{Executor::run($id,['nested'=>['access_token'=>'fixture-secret']],71,'en',$context);throw new LogicException('secret accepted');}catch(InvalidArgumentException $e){semanticAssert($e->getMessage()==='SECRET_FIELD_NOT_ALLOWED',$id.' secret rejection');}
 try{Executor::run($id,['oversized'=>str_repeat('a',1048576)],71,'en',$context);throw new LogicException('size accepted');}catch(InvalidArgumentException $e){semanticAssert($e->getMessage()==='INPUT_TOO_LARGE',$id.' size budget');}
 $ledger[$id]=['independent_expectations'=>'PASS','counterexample'=>'PASS','empty'=>'PASS','repeat'=>'PASS','secret_rejection'=>'PASS','size_limit'=>'PASS','html_pdf_locales'=>['en','ru','uk'],'elapsed_seconds'=>round(microtime(true)-$start,3),'fully_accepted'=>false,'remaining'=>'Complete branch-specific limits, HTTP/UI visual/a11y/PDF acceptance and real sources where required'];
}
if($out!=='')file_put_contents(dirname(__DIR__).'/'.$out.'/services-semantic.json',json_encode(['checks'=>$checks,'services'=>$ledger,'fully_accepted'=>0,'scope'=>'Independent bounded supplied-data contracts; not complete35 service certification'],JSON_PRETTY_PRINT));
echo "PASS $checks independent semantic assertions across35 services\n";
