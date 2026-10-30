<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineModelRouter.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\OfflineModelRouter;
function check112(bool $v,string $m):void {if(!$v)throw new RuntimeException($m);}
$p=OfflineAIService::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T00:00:00Z','field'=>'title','value'=>'example']],[]);
$base=['enabled'=>true,'admin_approved'=>true,'privacy_approved'=>true,'price_status'=>'VERIFIED','verified_at'=>'2026-10-21T09:00:00Z','quality_tier'=>'simple','provider'=>'groq','model'=>'sample-fast','estimated_input_tokens'=>1000,'max_output_tokens'=>1000,'input_per_million_micro_usd'=>100000,'output_per_million_micro_usd'=>100000];
$now=new DateTimeImmutable('2026-10-21T12:00:00Z');
$run=static fn(array $entry)=>OfflineModelRouter::choose($p,['one'=>$entry],10000,0,'simple',$now);
check112($run($base)['selection']!==null,'Fresh approved route');
foreach ([['verified_at'=>'2026-10-19T09:00:00Z','expected'=>'STALE_OR_FUTURE_PRICE'],['verified_at'=>'2026-10-22T09:00:00Z','expected'=>'STALE_OR_FUTURE_PRICE'],['verified_at'=>'2026-02-30T09:00:00Z','expected'=>'INVALID_VERIFICATION_TIME'],['input_per_million_micro_usd'=>0,'expected'=>'ZERO_RATE_NOT_APPROVED'],['price_status'=>'DEMO','expected'=>'PRICE_NOT_VERIFIED']] as $case){$reason=$case['expected'];unset($case['expected']);$result=$run(array_replace($base,$case));check112($result['selection']===null&&$result['rejected']['one']===$reason,'Expected '.$reason);}
check112($run($base)['can_execute']===false,'Offline only');
echo "Router freshness v112 OK\n";
