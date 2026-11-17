<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
$inputs=['action_plan'=>['findings'=>[['code'=>'TEST_FINDING','severity'=>'high']]],'growth_opportunities'=>['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>120]],'keywords'=>['query']],'ctr_opportunities'=>['gsc_metrics'=>[['query'=>'query','clicks'=>1,'impressions'=>100,'position'=>3]]]];
foreach($inputs as $service=>$input){
 $base=$gateway->executeVerified($service,$input);$bad=$input;$bad['api_key']='not-a-real-key';$cases=[[$bad,'SECRET_FIELD_NOT_ALLOWED']];$bad=$input;$bad['_source_context']=['extra'=>"\xff"];$cases[]=[$bad,'INVALID_TEXT'];$bad=$input;$bad['_source_context']=['extra'=>str_repeat('x',1048577)];$cases[]=[$bad,'INPUT_TOO_LARGE'];
 foreach($cases as [$data,$error]){try{$gateway->executeVerified($service,$data);throw new LogicException('COMMON_GUARD_BYPASS '.$service.' '.$error);}catch(InvalidArgumentException $e){if($e->getMessage()!==$error)throw $e;$n++;}}
 $again=$gateway->executeVerified($service,$input);if($again!==$base)throw new RuntimeException('VALID_LOCAL_RESULT_CHANGED '.$service);$n++;
 if($service==='action_plan'&&($base['result']['actions'][0]['priority']??null)!=='P1')throw new RuntimeException('LITERAL_ACTION_PRIORITY');
 if($service==='growth_opportunities'&&($base['result']['trend']['percent_change']??null)!=20)throw new RuntimeException('LITERAL_GROWTH');
}
echo json_encode(['status'=>'PASS','checks'=>$n,'services'=>array_keys($inputs),'scope'=>'Common secret/UTF8/size policy in3non-decline local paths;valid results unchanged;no external/provider/payment calls']).PHP_EOL;
