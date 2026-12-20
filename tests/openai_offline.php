<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflinePipeline.php';
use AIVisiory\AI\{OfflineAIService,OfflinePipeline};

$price=['provider'=>'openai','model'=>'gpt-4.1-mini','input_per_million_micro_usd'=>1000,
    'output_per_million_micro_usd'=>2000,'estimated_input_tokens'=>100,'max_output_tokens'=>4000,'price_status'=>'DEMO'];
$facts=[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T10:00:00Z','field'=>'title','value'=>'Contact client@example.org']];
$answer=['role'=>'assistant','content'=>json_encode(['findings'=>[['finding'=>'Review title','evidence_refs'=>['fact_0'],
    'confidence'=>'LOW','recommendation'=>'Check title','verification_method'=>'Read page']]],JSON_THROW_ON_ERROR)];
$ok=['choices'=>[['finish_reason'=>'stop','message'=>$answer]],'usage'=>['prompt_tokens'=>12,'completion_tokens'=>8,'total_tokens'=>20]];
$checks=0;
foreach(OfflineAIService::SUPPORTED as $service){
    $p=OfflinePipeline::build($service,$facts,[],$price,0);
    $request=$p['request_template'];
    if($request['endpoint']!=='https://api.openai.com/v1/chat/completions'||$request['body']['max_completion_tokens']!==2048
        ||isset($request['body']['max_tokens'])||$request['credentials_included']||$request['send_allowed']||$p['billable']
        ||$p['network_called']||$p['wallet_mutated']||!in_array('BUDGET_EXCEEDED',$p['preflight']['blockers'],true)
        ||str_contains(json_encode($request),'client@example.org'))throw new RuntimeException('Offline boundary');
    $read=static fn(array $fixture)=>OfflinePipeline::evaluateFixture($p,'openai',json_encode($fixture,JSON_THROW_ON_ERROR));
    $result=$read($ok);
    if($result['result']['count']!==1||$result['evidence_verified']||$result['provider_called'])throw new RuntimeException('Fixture');
    foreach([['error'=>['code'=>'rate_limit_exceeded']],['choices'=>[['finish_reason'=>'length']]],
        ['choices'=>[['message'=>['refusal'=>'declined']]]],['choices'=>[['message'=>['role'=>'user']]]],
        ['usage'=>['total_tokens'=>21]],['choices'=>[['message'=>['content'=>'invalid']]]],
        ['choices'=>[['message'=>['content'=>str_replace('fact_0','fact_8',$answer['content'])]]]]] as $change){
        try{$read(array_replace_recursive($ok,$change));}catch(InvalidArgumentException){++$checks;continue;}
        throw new RuntimeException('Rejected case accepted');
    }
}
echo 'PASS '.count(OfflineAIService::SUPPORTED)." services, $checks invalid envelopes rejected, no requests\n";
