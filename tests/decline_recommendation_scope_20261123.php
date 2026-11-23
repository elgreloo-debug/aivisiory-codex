<?php
declare(strict_types=1);
// Freeze only unit time to isolate source-scope identity from the analysis clock.
namespace AIVisiory\ServiceWorkbench { function gmdate(string $format):string {return \gmdate($format,1795392000);} }
namespace {
 require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
 use AIVisiory\ServiceWorkbench\Executor;
 $n=0;$setting=ini_get('serialize_precision');$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new \RuntimeException($why);$n++;};
 $scopeHashes=['c0dab593c29abd5edfc4d87c6daf4892ec611159e2c086907c5dc75b44427c48','3375cd82b42b5490777db9b467d6a89374985986adfb4c8a72c3b14987ca7aa4','51aef1b61fbc0d530d74f45bb68f602877bd3c9bc9ce8fc08b848ddaed814f28','c0dab593c29abd5edfc4d87c6daf4892ec611159e2c086907c5dc75b44427c48']; // Independent Python hashlib/json canonical ASCII fixtures.
 $scopes=[
  ['property'=>'resource-a','timezone'=>'UTC','filters'=>['country'=>'UA','device'=>'mobile'],'complete'=>true,'sampled'=>false],
  ['property'=>'resource-b','timezone'=>'UTC','filters'=>['country'=>'UA','device'=>'mobile'],'complete'=>true,'sampled'=>false],
  ['property'=>'resource-a','timezone'=>'UTC','filters'=>['country'=>'US','device'=>'mobile'],'complete'=>true,'sampled'=>false],
  ['sampled'=>false,'filters'=>['device'=>'mobile','country'=>'UA'],'timezone'=>'UTC','complete'=>true,'property'=>'resource-a'],
 ];
 try{
  foreach([-1,3] as $precision){ini_set('serialize_precision',(string)$precision);
   foreach(['en','ru','uk','ua'] as $lang)foreach([false,true] as $content)foreach([false,true] as $imported){
    $ids=[];
    foreach($scopes as $index=>$scope){
     $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]],'_source_context'=>$scope];
     if($content)$data['content_context']=['page_url'=>'https://example.com/scope','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($imported)$data['_input_origin']='USER_IMPORTED';
     $r=Executor::run('decline_detection',$data,7,$lang);
     $check($r['metrics']['alerts']===1&&count($r['recommendations'])===1,'literal one alert and advice');
     $rec=$r['recommendations'][0];$check(($rec['evidence']['observations']['declared_source_context_sha256']??null)===$scopeHashes[$index],'advice binds exact declared scope hash');$actual=$r['metric_provenance']['alerts']['sample_scope']['source_context']??null;$expected=$scope;
     if(is_array($actual)){ksort($actual);ksort($actual['filters']);}ksort($expected);ksort($expected['filters']);
     $check($actual===$expected,'declared resource and filters retained exactly in advice evidence');
     $check($r['input_provenance']['independently_verified']===false&&$r['detail']['data_quality']['independently_verified']===false,'scope declaration never becomes source verification');
     $ids[]=$rec['recommendation_id'];$check(ini_get('serialize_precision')===(string)$precision,'caller precision restored');
    }
    $check(count(array_unique(array_slice($ids,0,3)))===3,'different resource or filters must distinguish advice identity');
    $check($ids[0]===$ids[3],'object key order is not a different source');
   }
  }
  // Bounded maximum-series control: scope is stored in provenance,not copied into each alert.
  $history=[];$day=new \DateTimeImmutable('2024-01-01',new \DateTimeZone('UTC'));$v=9007199254740991;
  for($i=0;$i<365;$i++){$history[]=['date'=>$day->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$v];$v=$v>0?floor($v/2):9007199254740991;}
  $largeScope=$scopes[0];$largeScope['filters']['note']=str_repeat('x',15000);$sizes=[];
  foreach([false,true] as $content)foreach(['en','ru','uk','ua'] as $lang){$data=['history'=>$history,'_source_context'=>$largeScope];if($content)$data['content_context']=['page_url'=>'https://example.com/'.str_repeat('a',2028),'metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$r=Executor::run('decline_detection',$data,7,$lang);$json=\AIVisiory\Serialization\Json::encode($r,JSON_UNESCAPED_UNICODE);$check($r['metrics']['points_checked']===365&&$r['metrics']['alerts']===358&&count($r['recommendations'])===358,'maximum observations retained');$check(strlen($json)<=($content?6291456:2097152),'existing byte budget with large source scope');\AIVisiory\ServiceWorkbench\ReportBudget::assertFits('decline_detection',$r,$json);$n++;$sizes[($content?'content':'generic').'-'.$lang]=strlen($json);}
 }finally{if($setting!==false)ini_set('serialize_precision',$setting);}
 echo json_encode(['status'=>'PASS','checks'=>$n,'clock'=>'fixed unit clock','maximum_scope_report_bytes'=>$sizes,'scope'=>'Both decline branches/origins,4locales,precision-1/3;declared scope digest link to exact report provenance,different resource/filter identities,key-order invariance;not source authentication/full acceptance']).PHP_EOL;
}
