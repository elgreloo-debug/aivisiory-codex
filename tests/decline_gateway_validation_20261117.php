<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\ServiceWorkbench\Executor;
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');$base=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];$cases=[];$n=0;
$bad=$base;$bad['_source_context']=['filters'=>['api_key'=>'not-a-real-key']];$cases[]=['secret-field',$bad,'SECRET_FIELD_NOT_ALLOWED'];
$bad=$base;$deep=['value'=>1];for($i=0;$i<17;$i++)$deep=['nested'=>$deep];$bad['_source_context']=['filters'=>$deep];$cases[]=['deep-context',$bad,'INPUT_DEPTH'];
$bad=$base;$bad['_source_context']=['property'=>str_repeat('x',1048577)];$cases[]=['oversized-context',$bad,'INPUT_TOO_LARGE'];
$bad=$base;$bad['_source_context']=['property'=>"\xff"];$cases[]=['invalid-utf8-value',$bad,'INVALID_TEXT'];
$bad=$base;$bad['_source_context']=["\xff"=>'x'];$cases[]=['invalid-utf8-key',$bad,'INVALID_TEXT'];
$cases[]=['root-list',[1],'INVALID_SERVICE_INPUT'];
foreach([INF,NAN] as $i=>$value){$bad=$base;$bad['history'][1]['value']=$value;$cases[]=['nonfinite-'.$i,$bad,'INVALID_METRIC'];}
$bad=$base;$bad['_source_context']=['extra'=>new stdClass()];$cases[]=['unsupported-object',$bad,'INVALID_VALUE'];
$context=['page_url'=>'https://example.com/typed','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
// JSON-serializable wrong types for every required content field, independently
// specified by the declared page/count/day context contract.
foreach(array_keys($context) as $key)foreach([null,false,0,[]] as $i=>$value){$bad=$base;$bad['content_context']=$context;$bad['content_context'][$key]=$value;$cases[]=['typed-'.$key.'-'.$i,$bad,$key==='timezone'?'INVALID_SOURCE_TIMEZONE':'INVALID_CONTENT_CONTEXT'];}
foreach($cases as [$id,$input,$expected])foreach(['workbench','stateless'] as $path){
 try{$path==='workbench'?Executor::run('decline_detection',$input,7):$gateway->executeVerified('decline_detection',$input);throw new LogicException('INVALID_INPUT_ACCEPTED '.$path.' '.$id);}catch(InvalidArgumentException $e){if($e->getMessage()!==$expected)throw new RuntimeException('WRONG_ERROR '.$path.' '.$id.' '.$e->getMessage());$n++;}
}
foreach([false,true] as $content){$input=$base;if($content)$input['content_context']=['page_url'=>'https://example.com/valid','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$r=$gateway->executeVerified('decline_detection',$input);if($r['result']['metrics']['alerts']!==1||$r['result']['alerts'][0]['change_percent']!=-20)throw new RuntimeException('VALID_DATA_CHANGED');$n++;}
// The extra workbench validator is specific to decline, not a change to other services.
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Shared size/depth/secret guards on workbench and stateless decline;literal valid generic/content metrics retained;no API/provider/financial calls']).PHP_EOL;
