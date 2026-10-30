<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqTransport.php';
use AIVisiory\AI\GroqTransport;
use AIVisiory\AI\GroqIntegrationContract;
$template=['endpoint'=>GroqIntegrationContract::ENDPOINT,'method'=>'POST','provider'=>'groq','send_allowed'=>false,'credentials_included'=>false,'body'=>['model'=>'openai/gpt-oss-120b','response_format'=>['type'=>'json_object'],'messages'=>[['role'=>'system','content'=>'Only evidence'],['role'=>'user','content'=>'Example']],'max_tokens'=>100]];
try{GroqTransport::request($template,'gsk_'.str_repeat('a',32));throw new RuntimeException('Missing financial authorization accepted');}catch(LogicException $e){assert($e->getMessage()==='GROQ_FINANCIAL_AUTHORIZATION_REQUIRED');}
try{GroqTransport::request($template,'invalid',true);throw new RuntimeException('Invalid key accepted');}catch(InvalidArgumentException $e){assert($e->getMessage()==='INVALID_API_KEY_FORMAT');}
$bad=$template;$bad['endpoint']='http://127.0.0.1/';try{GroqTransport::request($bad,'',false);throw new RuntimeException('SSRF template accepted');}catch(InvalidArgumentException $e){assert($e->getMessage()==='UNSAFE_REQUEST_TEMPLATE');}
echo "Groq transport boundary v139 passed\n";

$approvedTemplate=$template;$approvedTemplate['send_allowed']=true;
try{GroqTransport::request($template,'gsk_'.str_repeat('a',32),true);throw new RuntimeException('UNAPPROVED_PROVIDER_STARTED');}catch(RuntimeException $e){assert($e->getMessage()==='EXTERNAL_INTEGRATION_NOT_APPROVED');}
