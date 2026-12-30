<?php
declare(strict_types=1);
/** Operator-only live smoke test. Does not use customer billing or persist responses. */
require_once __DIR__.'/../src/AI/GroqTransport.php';
use AIVisiory\AI\GroqTransport;
use AIVisiory\AI\GroqIntegrationContract;
if(PHP_SAPI!=='cli'){http_response_code(403);exit(1);}
require_once __DIR__.'/../src/AI/GroqRuntimeSecret.php';
ini_set('zend.exception_ignore_args','1');
try{$key=\AIVisiory\AI\GroqRuntimeSecret::load();}
catch(RuntimeException $e){fwrite(STDERR,"BLOCKED: ".$e->getMessage()."\n");exit(2);}
if(!extension_loaded('curl')){fwrite(STDERR,"BLOCKED: PHP cURL extension missing\n");exit(2);}
$model=getenv('GROQ_TEST_MODEL')?:'openai/gpt-oss-120b';
try{
 GroqIntegrationContract::model($model);
 $template=['endpoint'=>GroqIntegrationContract::ENDPOINT,'method'=>'POST','provider'=>'groq','send_allowed'=>false,'credentials_included'=>false,'body'=>['model'=>$model,'temperature'=>0,'stream'=>false,'max_tokens'=>160,'response_format'=>['type'=>'json_object'],'messages'=>[['role'=>'system','content'=>'Return exactly one JSON object with key "status" and string value "ok". No extra keys.'],['role'=>'user','content'=>'Return the JSON object now.']]]];
 $start=microtime(true);
 $response=GroqTransport::request($template,$key,true);
 $decoded=json_decode($response['raw'],true,32,JSON_THROW_ON_ERROR);
 $content=$decoded['choices'][0]['message']['content']??null;
 if(!is_string($content)||$content==='')throw new RuntimeException('GROQ_EMPTY_COMPLETION');
 $result=json_decode($content,true,16,JSON_THROW_ON_ERROR);
 if(!is_array($result)||($result['status']??null)!=='ok')throw new RuntimeException('GROQ_UNEXPECTED_JSON');
 echo json_encode(['status'=>'PASS','provider'=>'groq','model'=>$model,'http_status'=>$response['http_status'],'json_contract'=>'PASS','elapsed_ms'=>(int)round((microtime(true)-$start)*1000),'usage'=>$decoded['usage']??null,'customer_wallet_touched'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable $e){fwrite(STDERR,"FAIL: ".$e->getMessage()."\n");exit(1);}
