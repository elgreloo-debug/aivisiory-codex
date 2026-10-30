<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/ProviderRequestBuilder.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\ProviderExecutionPlan;
use AIVisiory\AI\ProviderRequestBuilder;
$p=OfflineAIService::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-10-20T12:00:00Z','field'=>'title','value'=>'Sample title']]);
foreach(['groq','claude'] as $provider){
 $price=['provider'=>$provider,'model'=>'test-model','input_per_million_micro_usd'=>1000,'output_per_million_micro_usd'=>2000,'estimated_input_tokens'=>100,'max_output_tokens'=>200,'price_status'=>'DEMO'];
 $plan=ProviderExecutionPlan::build($p,$price,1000);
 $r=ProviderRequestBuilder::build($p,$plan);
 if($r['send_allowed']!==false||$r['network_called']!==false||$r['credentials_included']!==false||$r['wallet_charged']!==false)throw new RuntimeException('Unsafe request');
 if(!str_contains(json_encode($r['body'],JSON_THROW_ON_ERROR),'fact_0'))throw new RuntimeException('Evidence lost');
 if($provider==='groq'&&!isset($r['body']['response_format']))throw new RuntimeException('Groq format');
 if($provider==='claude'&&!isset($r['body']['system']))throw new RuntimeException('Claude format');
}
try{ProviderRequestBuilder::build($p,['status'=>'LIVE','service_id'=>'content']);throw new RuntimeException('Accepted invalid preflight');}catch(InvalidArgumentException $e){}
echo "AI provider request templates v104 OK\n";
