<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqExecutionGate.php';
require_once __DIR__.'/../src/AI/ProviderExecutionPlan.php';
use AIVisiory\AI\GroqExecutionGate as G;
use AIVisiory\AI\ProviderExecutionPlan as P;
$t=['provider'=>'groq','endpoint'=>'https://api.groq.com/openai/v1/chat/completions','method'=>'POST','send_allowed'=>false,'credentials_included'=>false,'body'=>['model'=>'openai/gpt-oss-120b','response_format'=>['type'=>'json_object'],'max_tokens'=>128,'messages'=>[['role'=>'system','content'=>'JSON'],['role'=>'user','content'=>'test']]]];
$a=['privacy_reviewed'=>true,'explicit_execution_consent'=>true,'service_id'=>'content','approved_service_id'=>'content'];
$r=['status'=>'RESERVED','reservation_id'=>'r1','service_id'=>'content','model'=>'openai/gpt-oss-120b','max_provider_cost_micro_usd'=>100,'max_output_tokens'=>128];
$p=['status'=>'VERIFIED','verified_at'=>'2026-10-21'];
$x=G::inspect($t,$a,$r,$p);assert($x['blockers']===['PRICE_NOT_VERIFIED','RESERVATION_INPUT_LIMIT_REQUIRED','RESERVATION_REQUEST_BINDING_REQUIRED','LIVE_DISPATCH_NOT_IMPLEMENTED']&&!$x['can_execute']);
$cases=[[$a+[],array_merge($r,['model'=>'wrong']),$p,'RESERVATION_MODEL_MISMATCH'],[array_merge($a,['privacy_reviewed'=>false]),$r,$p,'PRIVACY_AND_CONSENT_REQUIRED'],[$a,array_merge($r,['status'=>'PENDING']),$p,'WALLET_RESERVATION_REQUIRED'],[$a,$r,['status'=>'STALE'],'PRICE_NOT_VERIFIED']];
foreach($cases as [$aa,$rr,$pp,$expected])assert(in_array($expected,G::inspect($t,$aa,$rr,$pp)['blockers'],true));
$prepared=['execution_mode'=>'OFFLINE_PREPARATION','service_id'=>'content','requires_human_privacy_review'=>true,'facts'=>[['source'=>'USER_INPUT','value'=>'test']]];
$price=['provider'=>'groq','model'=>'openai/gpt-oss-120b','input_per_million_micro_usd'=>100000,'output_per_million_micro_usd'=>100000,'estimated_input_tokens'=>100,'max_output_tokens'=>128,'price_status'=>'DEMO'];
assert(P::build($prepared,$price,100000)['model']==='openai/gpt-oss-120b');
echo "Groq execution gate v136 passed\n";
