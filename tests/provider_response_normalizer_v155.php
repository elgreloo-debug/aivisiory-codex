<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ProviderResponseNormalizer.php';
use AIVisiory\Platform\ProviderResponseNormalizer as N;
use AIVisiory\Platform\ProviderProtocolContracts as C;
$n=0;
foreach(['google_gsc','google_ga4'] as $p){
 try{C::get($p);throw new RuntimeException('unexpected outbound contract');}
 catch(InvalidArgumentException $e){if($e->getMessage()!=='UNKNOWN_PROTOCOL')throw $e;$n++;}
 if(C::retryDecision($p,429,false,true))throw new RuntimeException('unsafe Google write retry');
 $n++;
 $r=N::normalize($p,200,'{}');if(!$r['ok']||!$r['empty']||$r['data']['rows']!==[])throw new RuntimeException('empty rows '.$p);$n++;
 $r=N::normalize($p,200,'{"rows":[{"keys":["test"]}]}');if(!$r['ok']||$r['empty'])throw new RuntimeException('populated rows '.$p);$n++;
 try{N::normalize($p,200,'{"rows":"invalid"}');throw new RuntimeException('invalid rows accepted');}catch(UnexpectedValueException $e){$n++;}
}
$r=N::normalize('google_ga4',403,'{"error":{"message":"Permission denied"}}');if($r['ok']||$r['retryable'])throw new RuntimeException('permission error');$n++;
$r=N::normalize('google_gsc',429,'{"error":{"message":"Quota exceeded"}}');if($r['ok']||!$r['retryable'])throw new RuntimeException('quota error');$n++;
$r=N::normalize('dataforseo',200,'{"status_code":20000,"tasks":[{"status_code":40000,"status_message":"Task failed"}]}');if($r['ok']||count($r['task_errors'])!==1)throw new RuntimeException('task error missed');$n++;
$r=N::normalize('dataforseo',200,'{"status_code":20000,"tasks":[{"status_code":20000,"result":null}]}');if(!$r['ok'])throw new RuntimeException('valid task rejected');$n++;
foreach(['groq','anthropic','dataforseo','paypal'] as $p){if(C::retryDecision($p,503,false,true))throw new RuntimeException('unsafe write retry '.$p);$n++;}
try{N::normalize('groq',200,'not-json');throw new RuntimeException('invalid json accepted');}catch(UnexpectedValueException $e){$n++;}
echo "PASS {$n} provider response and retry regression checks\n";
