<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineModelRouter.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\OfflineModelRouter;
function must111(bool $b,string $m):void{if(!$b)throw new RuntimeException($m);}
$p=OfflineAIService::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-10-20T12:00:00Z','field'=>'title','value'=>'Title']],[]);
$base=['enabled'=>true,'admin_approved'=>true,'privacy_approved'=>true,'price_status'=>'VERIFIED','verified_at'=>'2026-10-21T00:00:00Z','estimated_input_tokens'=>1000,'max_output_tokens'=>1000,'input_per_million_micro_usd'=>100000,'output_per_million_micro_usd'=>100000];
$cheap=array_merge($base,['provider'=>'groq','model'=>'sample-fast','quality_tier'=>'simple']);
$strong=array_merge($base,['provider'=>'claude','model'=>'sample-deep','quality_tier'=>'complex','input_per_million_micro_usd'=>200000]);
$r=OfflineModelRouter::choose($p,['strong'=>$strong,'cheap'=>$cheap],10000,0,'simple',new DateTimeImmutable('2026-10-21T12:00:00Z'));
must111($r['selection']['provider']==='groq','Simple routing');
$r=OfflineModelRouter::choose($p,['cheap'=>$cheap,'strong'=>$strong],10000,0,'complex',new DateTimeImmutable('2026-10-21T12:00:00Z'));
must111($r['selection']['provider']==='claude','Complex routing');
must111(!$r['can_execute']&&!$r['provider_called']&&!$r['wallet_mutated']&&!$r['customer_can_choose_provider'],'No side effects');
$r=OfflineModelRouter::choose($p,['cheap'=>$cheap],1,0,'simple',new DateTimeImmutable('2026-10-21T12:00:00Z'));
must111($r['selection']===null&&$r['rejected']['cheap']==='BUDGET_EXCEEDED','Budget fails closed');
$r=OfflineModelRouter::choose($p,['cheap'=>array_merge($cheap,['price_status'=>'DEMO'])],10000,0,'simple',new DateTimeImmutable('2026-10-21T12:00:00Z'));
must111($r['selection']===null,'Unverified price blocked');
$r=OfflineModelRouter::choose($p,['cheap'=>array_merge($cheap,['admin_approved'=>false])],10000,0,'simple',new DateTimeImmutable('2026-10-21T12:00:00Z'));
must111($r['selection']===null,'Unapproved model blocked');
echo "Offline model router v111 OK\n";
