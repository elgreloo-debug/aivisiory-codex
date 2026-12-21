<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqTransport.php';
require_once __DIR__.'/../src/AI/GroqModelPolicy.php';
require_once __DIR__.'/../src/AI/GroqInvoiceReconciler.php';
use AIVisiory\AI\{GroqModelPolicy as Policy,GroqTransport,GroqInvoiceReconciler};
function verifyRoute(bool $test):void {
 if(!$test)throw new LogicException('Groq routing assertion failed');
}
$small=['model'=>Policy::SMALL];
$full=['model'=>Policy::FULL];
$catalog=['models'=>[Policy::SMALL=>$small,Policy::FULL=>$full]];
verifyRoute(Policy::select($full,'search_intent')===$full);
verifyRoute(Policy::select($catalog,'search_intent')===$small);
verifyRoute(Policy::select($catalog,'geo_readiness')===$full);
foreach([[$small,'content'],[['models'=>[Policy::FULL=>$full]],'search_intent'],[['models'=>[Policy::SMALL=>$full]],'ctr_opportunities'],[['model'=>'other'],'action_plan']] as [$config,$service]){
 try{Policy::select($config,$service);throw new LogicException('Unsafe selection');}
 catch(InvalidArgumentException $e){verifyRoute($e->getMessage()==='INVALID_GROQ_PRICING');}
}
try{
 Policy::boundModel(['template'=>['body'=>$small],'provider_pricing'=>$full,'service'=>'search_intent']);
 throw new LogicException('Mismatched pricing');
}catch(RuntimeException $e){verifyRoute($e->getMessage()==='GROQ_MODEL_BINDING_MISMATCH');}
$row=['provider_request_id'=>'demo-1','currency'=>'USD','prompt_tokens'=>100,'completion_tokens'=>20,'amount_micro_usd'=>35];
verifyRoute(GroqInvoiceReconciler::compare([$row+$small],[$row+$full])['status']==='MISMATCH');
foreach([[400,'json_validate_failed','GROQ_JSON_VALIDATION'],[403,'model_access_denied','GROQ_MODEL_PERMISSION'],[403,'private','GROQ_FORBIDDEN'],[400,'private','GROQ_BAD_REQUEST']] as [$status,$code,$expected]){
 verifyRoute(GroqTransport::rejection($status,json_encode(['error'=>['code'=>$code,'message'=>'private']]))===$expected);
}
echo "PASS model selection, quote binding, invoice and safe rejection codes\n";
