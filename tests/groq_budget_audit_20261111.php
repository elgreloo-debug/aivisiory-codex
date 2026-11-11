<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqServiceIntegration.php';require_once __DIR__.'/../src/AI/GroqExecutionGate.php';
use AIVisiory\AI\{OfflineAIService as A,ProviderExecutionPlan as P,ProviderRequestBuilder as B,GroqIntegrationContract as C,GroqExecutionGate as G};
$n=0;function ba(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}
$f=A::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-11-11T00:00:00Z','field'=>'page_title','value'=>'Example']]);
$price=['provider'=>'groq','model'=>'openai/gpt-oss-120b','input_per_million_micro_usd'=>1000000,'output_per_million_micro_usd'=>2000000,'estimated_input_tokens'=>100,'max_output_tokens'=>200,'price_status'=>'DEMO'];
$p=P::build($f,$price,100000);$r=B::build($f,$p);ba($r['body']['max_tokens']===200,'quoted200 outputtokens must not become2048');ba($p['estimated_upper_cost_micro_usd']===500,'independent100+400 microUSD arithmetic');
foreach([1,128,512,2048,4096,16000] as $cap){$price['max_output_tokens']=$cap;$plan=P::build($f,$price,100000);$request=B::build($f,$plan);ba($request['body']['max_tokens']===min($cap,2048),'outputbound '.$cap);C::inspectRequest($request);}
$bad=$p;unset($bad['max_output_tokens']);try{B::build($f,$bad);throw new LogicException('missing token budget accepted');}catch(InvalidArgumentException $e){ba(true,'missing cap rejected');}
foreach([['n'=>2],['tools'=>[]],['max_completion_tokens'=>10000],['temperature'=>NAN],['reasoning_effort'=>'unbounded'],['reasoning_effort'=>null],['temperature'=>null],['stream'=>null]] as $extra){$bad=$r;$bad['body']=array_replace($bad['body'],$extra);try{C::inspectRequest($bad);throw new LogicException('extra provider parameter accepted');}catch(InvalidArgumentException $e){ba(true,'unsafe body rejected');}}
$approval=['privacy_reviewed'=>true,'explicit_execution_consent'=>true,'service_id'=>'content','approved_service_id'=>'content'];$reserve=['status'=>'RESERVED','reservation_id'=>'r1','service_id'=>'content','model'=>'openai/gpt-oss-120b','max_provider_cost_micro_usd'=>1000,'max_output_tokens'=>100];$pricing=['status'=>'VERIFIED','verified_at'=>'2026-11-11'];
$g=G::inspect($r,$approval,$reserve,$pricing);ba(in_array('RESERVATION_TOKEN_LIMIT_MISMATCH',$g['blockers'],true),'reservation tokenbinding');unset($reserve['max_output_tokens']);ba(in_array('RESERVATION_TOKEN_LIMIT_REQUIRED',G::inspect($r,$approval,$reserve,$pricing)['blockers'],true),'legacy reservation blocked');ba(!$g['can_execute']&&!$g['wallet_charged'],'no live activation');
echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Quoted vs requested token caps, safe provider parameters, reservation binding;no real prices or network'])."\n";
