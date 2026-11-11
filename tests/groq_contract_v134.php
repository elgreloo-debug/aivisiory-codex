<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqIntegrationContract.php';
use AIVisiory\AI\GroqIntegrationContract as G;
assert(G::model('openai/gpt-oss-120b')==='openai/gpt-oss-120b');
foreach(['','../test','openai//model',"model\r\nHeader: X",'https://example.org'] as $bad){try{G::model($bad);assert(false);}catch(InvalidArgumentException $e){}}
$valid=['endpoint'=>G::ENDPOINT,'method'=>'POST','provider'=>'groq','send_allowed'=>false,'credentials_included'=>false,'body'=>['model'=>'openai/gpt-oss-120b','response_format'=>['type'=>'json_object'],'max_tokens'=>2048,'messages'=>[['role'=>'system','content'=>'Return JSON'],['role'=>'user','content'=>'Safe example']]]];
assert(G::inspectRequest($valid)['live_tested']===false);
foreach([['send_allowed'=>true],['endpoint'=>'https://example.org'],['credentials_included'=>true]] as $mutation){try{G::inspectRequest(array_replace($valid,$mutation));assert(false);}catch(InvalidArgumentException $e){}}
assert(!str_contains(file_get_contents(__DIR__.'/../src/AI/GroqIntegrationContract.php'),'gsk_'));
echo "Groq contract v134 passed\n";
require_once __DIR__.'/../src/AI/ProviderRequestBuilder.php';
$prepared=['execution_mode'=>'OFFLINE_PREPARATION','requires_human_privacy_review'=>true,'service_id'=>'test-service','facts'=>[]];
$preflight=['status'=>'OFFLINE_PREFLIGHT_ONLY','can_execute'=>false,'service_id'=>'test-service','provider'=>'groq','model'=>'openai/gpt-oss-120b','max_output_tokens'=>2048];
$built=AIVisiory\AI\ProviderRequestBuilder::build($prepared,$preflight);
assert(G::inspectRequest($built)['model']==='openai/gpt-oss-120b');
