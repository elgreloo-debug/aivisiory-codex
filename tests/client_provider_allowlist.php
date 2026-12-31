<?php
declare(strict_types=1);
use AIVisiory\AI\{ModelRegistry,ProviderRequestBuilder,ProviderExecutionPlan,ProviderResponseNormalizer,OfflineProviderFixtureAdapter};
foreach(['ModelRegistry','ProviderRequestBuilder','OfflineProviderFixtureAdapter'] as $name)require_once __DIR__."/../src/AI/$name.php";
function mustRejectProvider(callable $call):void{
 try{$call();}catch(InvalidArgumentException $e){return;}
 throw new LogicException('Unsupported provider accepted');
}
$prepared=['execution_mode'=>'OFFLINE_PREPARATION','requires_human_privacy_review'=>true,'service_id'=>'content','facts'=>[]];
$row=['enabled'=>false,'admin_approved'=>false,'privacy_approved'=>false,'price_status'=>'DEMO','verified_at'=>null,
 'quality_tier'=>'simple','input_per_million_micro_usd'=>1,'output_per_million_micro_usd'=>1,'estimated_input_tokens'=>100,'max_output_tokens'=>100];
$registry=fn($item)=>ModelRegistry::validate(['schema_version'=>1,'models'=>['model_a'=>$item]]);
$response=json_encode(['choices'=>[['finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>'{"findings":[]}']]],
 'usage'=>['prompt_tokens'=>10,'completion_tokens'=>10,'total_tokens'=>20]],JSON_THROW_ON_ERROR);
foreach(['groq'=>'api.groq.com','openai'=>'api.openai.com'] as $provider=>$host){
 $item=['provider'=>$provider,'model'=>'demo-model']+$row;
 $registry($item);
 $plan=ProviderExecutionPlan::build($prepared,$item,100);
 $request=ProviderRequestBuilder::build($prepared,$plan);
 if(parse_url($request['endpoint'],PHP_URL_HOST)!==$host||$request['send_allowed']!==false)throw new LogicException('Unsafe template');
 ProviderResponseNormalizer::normalize($prepared,$provider,$response);
}
foreach(['anthropic','claude','other'] as $blocked){
 $item=['provider'=>$blocked,'model'=>'demo-model']+$row;
 mustRejectProvider(fn()=>$registry($item));
 mustRejectProvider(fn()=>ProviderExecutionPlan::build($prepared,$item,100));
 mustRejectProvider(fn()=>ProviderRequestBuilder::build($prepared,['provider'=>$blocked]+$plan));
 mustRejectProvider(fn()=>ProviderResponseNormalizer::normalize($prepared,$blocked,'{"stop_reason":"end_turn","content":[{"type":"text","text":"{\\"findings\\":[]}"}],"usage":{"input_tokens":1,"output_tokens":1}}'));
 mustRejectProvider(fn()=>OfflineProviderFixtureAdapter::normalize($prepared,$blocked));
}
echo "PASS client provider selection, offline templates, fixtures and responses\n";
