<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
require_once __DIR__.'/../src/ServiceWorkbench/FormSchemas.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Csv,FormSchemas};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/semantic_acceptance_20261103/services.json'),true,512,JSON_THROW_ON_ERROR);$n=0;$services=[];
function am(bool $ok,string $message):void{global $n;$n++;if(!$ok)throw new RuntimeException($message);}
function amPath(array $r,string $path):mixed{$v=$r;foreach(explode('.',$path) as $key){if(str_starts_with($key,'@')){$matches=array_values(array_filter($v,static fn($x)=>is_array($x)&&($x['code']??null)===substr($key,1)));am(count($matches)===1,'unique check '.$path);$v=$matches[0];}else{am(is_array($v)&&array_key_exists($key,$v),'path '.$path);$v=$v[$key];}}return $v;}
function amExpected(array $r,array $expect,string $id):void{foreach($expect as $path=>$value){$actual=amPath($r,$path);am((is_int($value)||is_float($value))&&(is_int($actual)||is_float($actual))?abs($actual-$value)<1e-10:$actual===$value,$id.' independent '.$path);}}
function amReject(string $id,array $data,int $project,array $context,string $error):void{try{Executor::run($id,$data,$project,'en',$context);throw new LogicException('invalid accepted '.$id);}catch(InvalidArgumentException $e){am($e->getMessage()===$error,$id.' expected '.$error.' got '.$e->getMessage());}}
$baseline=Executor::run('page_seo',['html'=>$f['html_baseline']],71,'en',['url'=>$f['url']]);$context=['url'=>$f['url'],'records'=>[['id'=>91,'service_id'=>'page_seo','source'=>'USER_SUPPLIED_HTML','state'=>'PARTIAL','created_at'=>'2026-11-03 12:00:00','issues'=>0]],'report'=>['id'=>91,'created_at'=>'2026-11-03 12:00:00','result'=>$baseline]];
$registry=array_column(json_decode(file_get_contents(__DIR__.'/../config/services.json'),true),'id');$ids=array_keys($f['cases']);sort($registry);sort($ids);am($registry===$ids&&count($ids)===35,'exact canonical35');
$deep=['a'=>1];for($i=0;$i<18;$i++)$deep=['a'=>$deep];
foreach($f['cases'] as $id=>$case){$start=hrtime(true);$startN=$n;
 foreach(['en','ru','uk'] as $lang){$r=Executor::run($id,$case['input'],71,$lang,$context);amExpected($r,$case['expected_paths'],$id);$saved=['id'=>91,'created_at'=>'2026-11-03 12:00:00','result'=>$r];$before=json_encode($saved);$html=View::render($saved,$lang);$csv=Csv::render($r);am($html!==''&&$csv!=='',$id.' local exports');am(json_encode($saved)===$before,$id.' export immutability');am($r['project_id']===71&&$r['billing_status']==='NOT_BILLABLE',$id.' local scope');}
 $opposite=Executor::run($id,$case['counterexample_input'],71,'en',array_replace($context,$case['counterexample_context']??[]));amExpected($opposite,$case['counterexample_expected_paths'],$id.' counterexample');
 $empty=Executor::run($id,[],71,'en',$context);am($id==='history'?$empty['metrics']['records']===1:in_array($empty['status'],['NEEDS_DATA','NEEDS_CONNECTION'],true),$id.' empty');
 $repeat=Executor::run($id,$case['input'],71,'en',$context);am($repeat['metrics']===$r['metrics'],$id.' repeat');
 foreach([0,-1] as $project)amReject($id,$case['input'],$project,$context,'INVALID_PROJECT');
 foreach(['access_token','refresh_token','authorization','cookie','password','private_key'] as $secret)amReject($id,['nested'=>[$secret=>'synthetic']],71,$context,'SECRET_FIELD_NOT_ALLOWED');
 amReject($id,['bad'=>"\xff"],71,$context,'INVALID_TEXT');amReject($id,['bad'=>INF],71,$context,'INVALID_METRIC');amReject($id,$deep,71,$context,'INPUT_DEPTH');amReject($id,['oversized'=>str_repeat('x',1048576)],71,$context,'INPUT_TOO_LARGE');
 $services[$id]=['status'=>'BOUNDED_PASS','assertions'=>$n-$startN,'duration_ms'=>round((hrtime(true)-$start)/1e6,3),'covered'=>['controlled_positive','counterexample','empty','repeat','invalid_project','nested_secret_fields','invalid_utf8','nonfinite_metric','depth_limit','input_byte_limit','html_csv_locales','export_immutability'],'not_covered'=>['all_algorithm_branches','service_specific_row_boundaries','timeout_cancellation_races','HTTP_persistence_ACL','browser_mobile_offline','manual_PDF_reading_order','screen_reader','provider_authenticity'],'form_branches'=>count(FormSchemas::all()[$id]['branches']),'fully_accepted'=>false];
}
$out=getenv('AIVISIORY_MATRIX_OUT')?:null;$report=['status'=>'PASS','assertions'=>$n,'services'=>$services,'fully_accepted_services'=>0,'scope'=>'Cross-cutting matrix only, not full branch acceptance. PDF proof is separate.'];
if($out!==null){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file($out.'/receipt.json')||is_file($out.'/matrix.json'))throw new RuntimeException('INVALID_OR_SEALED_OUTPUT');if(!is_dir($out))mkdir($out,0775,true);file_put_contents($out.'/matrix.json',json_encode($report,JSON_PRETTY_PRINT)."\n");}
echo json_encode(['status'=>'PASS','assertions'=>$n,'services'=>count($services)])."\n";
