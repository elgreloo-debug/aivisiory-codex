<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqFixtureReview.php';
require_once __DIR__.'/../src/AI/OfflineAIService.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\GroqFixtureReview;
$matrix=[];
foreach(OfflineAIService::SUPPORTED as $service){
 $facts=[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T11:00:00Z','field'=>'page_title','value'=>'Example page title']];
 $prepared=OfflineAIService::prepare($service,$facts,['objective'=>'Improve site usefulness','language'=>'en']);
 $finding=['finding'=>'Title needs manual review','evidence_refs'=>['fact_0'],'confidence'=>'LOW','recommendation'=>'Compare the title with the visible page content','verification_method'=>'Inspect the rendered page'];
 $envelope=['object'=>'chat.completion','model'=>'openai/gpt-oss-120b','choices'=>[['index'=>0,'finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>json_encode(['findings'=>[$finding]],JSON_THROW_ON_ERROR)]]],'usage'=>['prompt_tokens'=>30,'completion_tokens'=>35,'total_tokens'=>65]];
 $ok=GroqFixtureReview::review($prepared,'openai/gpt-oss-120b',json_encode($envelope,JSON_THROW_ON_ERROR));
 if($ok['normalized']['service_id']!==$service||$ok['normalized']['count']!==1||$ok['provider_called']!==false)throw new RuntimeException('Fixture failure: '.$service);
 $bad=$envelope;$bad['choices'][0]['message']['content']=json_encode(['findings'=>[array_merge($finding,['evidence_refs'=>['fact_999']])]],JSON_THROW_ON_ERROR);
 $rejected=false;try{GroqFixtureReview::review($prepared,'openai/gpt-oss-120b',json_encode($bad,JSON_THROW_ON_ERROR));}catch(InvalidArgumentException $e){$rejected=true;}
 if(!$rejected)throw new RuntimeException('Unsupported evidence accepted: '.$service);
 $matrix[$service]=['fixture'=>'PASS','invalid_evidence'=>'REJECTED','live_groq'=>'NOT_TESTED','real_analysis'=>'NOT_TESTED'];
}
if(count($matrix)!==9)throw new RuntimeException('Missing service');
file_put_contents(__DIR__.'/../GROQ_TEST_MATRIX_v138.json',json_encode(['model'=>'openai/gpt-oss-120b','type'=>'OFFLINE_MOCK_ONLY','provider_requests'=>0,'services'=>$matrix],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");
echo 'Groq service matrix: '.count($matrix).' offline fixtures PASS; live API NOT TESTED'.PHP_EOL;
