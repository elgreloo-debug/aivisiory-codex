<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqServiceIntegration.php';
use AIVisiory\AI\GroqServiceIntegration;
use AIVisiory\AI\OfflineAIService;
$pricing=['provider'=>'groq','model'=>'openai/gpt-oss-120b','input_per_million_micro_usd'=>100000,'output_per_million_micro_usd'=>200000,'estimated_input_tokens'=>100,'max_output_tokens'=>200,'price_status'=>'DEMO','verified_at'=>null];
foreach(OfflineAIService::SUPPORTED as $service){
 $facts=[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T12:00:00Z','field'=>'page_title','value'=>'Example title']];
 $plan=GroqServiceIntegration::prepare($service,$facts,['objective'=>'Improve content'],$pricing,100000);
 if($plan['live_enabled']!==false||$plan['template']['send_allowed']!==false||$plan['preflight']['can_execute']!==false)throw new RuntimeException('Unsafe live enablement');
 $finding=['finding'=>'Review page title','evidence_refs'=>['fact_0'],'confidence'=>'LOW','recommendation'=>'Compare with page content','verification_method'=>'Manual inspection'];
 $envelope=['object'=>'chat.completion','model'=>'openai/gpt-oss-120b','choices'=>[['index'=>0,'finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>json_encode(['findings'=>[$finding]],JSON_THROW_ON_ERROR)]]],'usage'=>['prompt_tokens'=>30,'completion_tokens'=>35,'total_tokens'=>65]];
 $raw=json_encode($envelope,JSON_THROW_ON_ERROR);
 $review=GroqServiceIntegration::verifyFixture($plan,$raw);
 if($review['review']['normalized']['count']!==1||$review['provider_called']!==false)throw new RuntimeException('Integration fixture failure');
 $bad=$envelope;$bad['choices'][0]['message']['content']=json_encode(['findings'=>[array_merge($finding,['evidence_refs'=>['fact_999']])]],JSON_THROW_ON_ERROR);
 try{GroqServiceIntegration::verifyFixture($plan,json_encode($bad,JSON_THROW_ON_ERROR));throw new RuntimeException('Unsupported evidence accepted');}catch(InvalidArgumentException $e){}
}
echo 'Groq service integration: 9/9 offline pipelines pass; live execution disabled'.PHP_EOL;
