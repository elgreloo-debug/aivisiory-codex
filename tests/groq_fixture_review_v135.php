<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqFixtureReview.php';
require_once __DIR__.'/../src/AI/OfflineAIService.php';
use AIVisiory\AI\GroqFixtureReview as R;
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\ModelRegistry;
$p=OfflineAIService::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T10:00:00Z','field'=>'title','value'=>'Example']]);
$findings=['findings'=>[['finding'=>'Review title','evidence_refs'=>['fact_0'],'confidence'=>'LOW','recommendation'=>'Review manually','verification_method'=>'Compare rendered title']]];
$base=['object'=>'chat.completion','model'=>'openai/gpt-oss-120b','choices'=>[['index'=>0,'finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>json_encode($findings,JSON_THROW_ON_ERROR)]]],'usage'=>['prompt_tokens'=>25,'completion_tokens'=>30,'total_tokens'=>55]];
$check=R::review($p,'openai/gpt-oss-120b',json_encode($base,JSON_THROW_ON_ERROR));
assert($check['normalized']['count']===1 && $check['provider_called']===false && $check['usage']['total_tokens']===55);
foreach(['model'=>static function(&$d){$d['model']='other-model';},'finish'=>static function(&$d){$d['choices'][0]['finish_reason']='length';},'usage'=>static function(&$d){$d['usage']['total_tokens']=56;},'role'=>static function(&$d){$d['choices'][0]['message']['role']='tool';},'content'=>static function(&$d){$d['choices'][0]['message']['content']='not json';},'error'=>static function(&$d){$d['error']=['message'=>'secret data'];}] as $name=>$change){$bad=$base;$change($bad);try{R::review($p,'openai/gpt-oss-120b',json_encode($bad,JSON_THROW_ON_ERROR));throw new RuntimeException('Accepted '.$name);}catch(InvalidArgumentException $e){}}
require_once __DIR__.'/../src/AI/ModelRegistry.php';
$registry=json_decode(file_get_contents(__DIR__.'/../config/ai_model_registry.example.json'),true,32,JSON_THROW_ON_ERROR);
$registry['models']['example_groq_disabled']['model']='openai/gpt-oss-120b';
assert(isset(ModelRegistry::validate($registry)['example_groq_disabled']));
echo "Groq fixture review v135 passed\n";
