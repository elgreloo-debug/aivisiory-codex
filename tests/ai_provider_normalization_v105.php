<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/ProviderResponseNormalizer.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\ProviderResponseNormalizer;
$p=OfflineAIService::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T10:00:00Z','field'=>'title','value'=>'Example']]);
$findings=['findings'=>[['finding'=>'Review title','evidence_refs'=>['fact_0'],'confidence'=>'LOW','recommendation'=>'Review manually','verification_method'=>'Compare rendered title']]];
$content=json_encode($findings,JSON_THROW_ON_ERROR);
$groq=json_encode(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$content]]],'usage'=>['prompt_tokens'=>12,'completion_tokens'=>8,'total_tokens'=>20]],JSON_THROW_ON_ERROR);
$claude=json_encode(['stop_reason'=>'end_turn','content'=>[['type'=>'text','text'=>$content]],'usage'=>['input_tokens'=>12,'output_tokens'=>8]],JSON_THROW_ON_ERROR);
foreach(['groq'=>$groq,'claude'=>$claude] as $provider=>$raw){$r=ProviderResponseNormalizer::normalize($p,$provider,$raw);if($r['count']!==1||$r['provider_called']!==false||$r['provider_verified']!==false)throw new RuntimeException('Normalization failed');}
$bad=[['groq',json_encode(['choices'=>[['finish_reason'=>'length','message'=>['content'=>$content]]]])],['claude',json_encode(['stop_reason'=>'max_tokens','content'=>[['type'=>'text','text'=>$content]]])],['groq',json_encode(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>'{"findings":[{"finding":"x","evidence_refs":["fact_9"],"confidence":"HIGH","recommendation":"y","verification_method":"z"}]}']]]])]];
foreach($bad as [$provider,$raw]){$failed=false;try{ProviderResponseNormalizer::normalize($p,$provider,$raw);}catch(InvalidArgumentException $e){$failed=true;}if(!$failed)throw new RuntimeException('Unsafe response accepted');}
echo "AI provider normalization v105 OK\n";
