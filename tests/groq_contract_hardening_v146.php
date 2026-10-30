<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqIntegrationContract.php';
use AIVisiory\AI\GroqIntegrationContract as C;
$valid=['endpoint'=>C::ENDPOINT,'method'=>'POST','provider'=>'groq','send_allowed'=>false,'credentials_included'=>false,'body'=>['model'=>'openai/gpt-oss-120b','response_format'=>['type'=>'json_object'],'max_tokens'=>512,'messages'=>[['role'=>'system','content'=>'Return JSON'],['role'=>'user','content'=>'Analyze title']]]];
C::inspectRequest($valid);
$mutations=[
 ['model'=>['unsafe']],['max_tokens'=>'512'],['max_tokens'=>true],['max_tokens'=>2049],['max_tokens'=>0],
 ['messages'=>[['role'=>'system','content'=>'ok'],['role'=>'user','content'=>[]]]],
 ['messages'=>[['role'=>'system','content'=>'ok'],['role'=>'user','content'=>'   ']]],
 ['stream'=>true],['stream'=>1]
];
foreach($mutations as $i=>$mutation){$test=$valid;$test['body']=array_replace($valid['body'],$mutation);$rejected=false;try{C::inspectRequest($test);}catch(InvalidArgumentException $e){$rejected=true;}if(!$rejected)throw new RuntimeException('Unsafe mutation accepted: '.$i);}
echo 'v146 contract hardening: '.count($mutations).' unsafe mutations rejected'.PHP_EOL;
