<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflinePipeline.php';
use AIVisiory\AI\OfflinePipeline;
$facts=[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T10:00:00Z','field'=>'title','value'=>'Email test@example.com title']];
foreach(['groq','claude'] as $provider){
 $price=['provider'=>$provider,'model'=>'fixture-model','input_per_million_micro_usd'=>1000,'output_per_million_micro_usd'=>2000,'estimated_input_tokens'=>100,'max_output_tokens'=>200,'price_status'=>'DEMO'];
 $p=OfflinePipeline::build('content',$facts,['objective'=>'Improve title'], $price,1000);
 if($p['request_template']['send_allowed']!==false||$p['preflight']['can_execute']!==false||$p['billable']!==false||$p['wallet_mutated']!==false)throw new RuntimeException('Offline boundary failed');
 $encoded=json_encode($p['request_template']['body'],JSON_THROW_ON_ERROR);
 if(str_contains($encoded,'test@example.com')||!str_contains($encoded,'REDACTED_EMAIL'))throw new RuntimeException('Privacy boundary failed');
 $finding=['findings'=>[['finding'=>'Title review','evidence_refs'=>['fact_0'],'confidence'=>'LOW','recommendation'=>'Review title','verification_method'=>'Manual comparison']]];
 $content=json_encode($finding,JSON_THROW_ON_ERROR);
 $fixture=$provider==='groq'?['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$content]]],'usage'=>['prompt_tokens'=>12,'completion_tokens'=>8,'total_tokens'=>20]]:['stop_reason'=>'end_turn','content'=>[['type'=>'text','text'=>$content]],'usage'=>['input_tokens'=>12,'output_tokens'=>8]];
 $r=OfflinePipeline::evaluateFixture($p,$provider,json_encode($fixture,JSON_THROW_ON_ERROR));
 if($r['result']['count']!==1||$r['evidence_verified']!==false||$r['provider_called']!==false)throw new RuntimeException('Fixture result invalid');
 $failed=false;try{OfflinePipeline::evaluateFixture($p,$provider==='groq'?'claude':'groq',json_encode($fixture,JSON_THROW_ON_ERROR));}catch(InvalidArgumentException $e){$failed=true;}if(!$failed)throw new RuntimeException('Provider mismatch accepted');
}
echo "Offline AI pipeline v106 OK\n";
