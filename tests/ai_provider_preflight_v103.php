<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/ProviderExecutionPlan.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\ProviderExecutionPlan;
function check103(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$prepared=OfflineAIService::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-10-20T12:00:00Z','field'=>'title','value'=>'Page title']],['objective'=>'Improve title']);
$price=['provider'=>'groq','model'=>'sample-model','input_per_million_micro_usd'=>1000000,'output_per_million_micro_usd'=>2000000,'estimated_input_tokens'=>1000,'max_output_tokens'=>2000,'price_status'=>'DEMO'];
$r=ProviderExecutionPlan::build($prepared,$price,10000);
check103($r['estimated_upper_cost_micro_usd']===5000,'Cost estimate');
check103(!$r['can_execute']&&!$r['provider_called']&&!$r['wallet_reserved'],'No execution');
check103(in_array('PROVIDER_PRICE_NOT_VERIFIED',$r['blockers'],true),'Unverified price');
$r=ProviderExecutionPlan::build($prepared,$price,4000);
check103(in_array('BUDGET_EXCEEDED',$r['blockers'],true),'Budget enforcement');
$failed=false;try{ProviderExecutionPlan::build($prepared,array_merge($price,['estimated_input_tokens'=>-1]),10000);}catch(InvalidArgumentException $e){$failed=true;}check103($failed,'Reject invalid tokens');
$failed=false;try{ProviderExecutionPlan::build(array_merge($prepared,['requires_human_privacy_review'=>false]),$price,10000);}catch(InvalidArgumentException $e){$failed=true;}check103($failed,'Privacy review boundary');
echo "AI provider offline preflight v103 OK\n";
