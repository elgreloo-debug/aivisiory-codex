<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Input.php';
require_once __DIR__.'/../src/Finance/JobBillingPolicy.php';
use AIVisiory\ServiceWorkbench\Input;
use AIVisiory\Finance\JobBillingPolicy;
$n=0;
function reject(callable $f,string $name):void {global $n;try{$f();throw new RuntimeException('ACCEPTED_'.$name);}catch(InvalidArgumentException|DomainException $e){$n++;}}
foreach(['password','api_key','access_token','refresh_token','authorization','cookie','client_secret','private_key'] as $key){reject(fn()=>Input::clean(['nested'=>[['nested'=>[$key=>'secret']]]]),'secret_'.$key);}
foreach([['date'=>'2026-02-30'],['date'=>'2026-13-01'],['date'=>'2026-01-00']] as $c){reject(fn()=>Input::date($c['date']),'date');}
foreach([['start'=>'2026-10-02','end'=>'2026-10-01']] as $c){reject(fn()=>Input::period($c),'period');}
foreach([NAN,INF,-INF,-1,1000000000001,'1',true] as $v){reject(fn()=>Input::number($v),'number');}
foreach(['1e3',' 1','01','-1','1.0',true,1.2,null,str_repeat('9',30)] as $v){reject(fn()=>JobBillingPolicy::parseDatabaseCents($v),'db_cents');}
foreach([['status'=>'SUCCEEDED','result_verified'=>false],['status'=>'SUCCEEDED','result_verified'=>'true']] as $job){$decision=JobBillingPolicy::settlementDecision($job,['state'=>'RUNNING','reserved_cents'=>100],100);if($decision!=='MANUAL_RECONCILIATION')throw new RuntimeException('UNVERIFIED_CHARGE');$n++;}
$decision=JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED','result_verified'=>true],['state'=>'RUNNING','reserved_cents'=>100],101);if($decision!=='MANUAL_RECONCILIATION')throw new RuntimeException('OVER_RESERVE_CHARGE');$n++;
$decision=JobBillingPolicy::settlementDecision(['status'=>'SUCCEEDED','result_verified'=>true],['state'=>'RUNNING','reserved_cents'=>100],100);if($decision!=='ELIGIBLE_FOR_TRANSACTIONAL_SETTLEMENT')throw new RuntimeException('VALID_CHARGE_REJECTED');$n++;
echo "PASS v448 business boundary assertions=$n\n";
