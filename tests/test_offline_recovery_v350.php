<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobRecoveryAudit.php';
use AIVisiory\Services\OfflineJobLifecycle as L;
use AIVisiory\Services\OfflineJobRecoveryAudit as A;
function check(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
$now=new DateTimeImmutable('2026-10-26T12:00:00+00:00');
$created=L::create('job_1','seo_audit');
$validated=L::advance($created,'VALIDATED');
$running=L::advance($validated,'RUNNING');
$failed=L::advance($running,'FAILED','SERVICE_EXECUTION_FAILED');
check(A::classify($running,'2026-10-26 11:00:00',$now)['action']==='MANUAL_RECONCILIATION_REQUIRED','stale running');
check(A::classify($validated,'2026-10-26 11:00:00',$now)['action']==='ELIGIBLE_FOR_TRUSTED_WORKER','validated');
check(A::classify($created,'2026-10-26 11:00:00',$now)['action']==='AWAITING_INPUT','created');
check(A::classify($failed,'2026-10-26 11:00:00',$now)['action']==='TERMINAL','terminal');
check(A::classify($running,'2026-10-26 11:59:00',$now)['action']==='WAIT','fresh');
check(A::classify($running,'2026-10-26 11:00:00',$now)['safe_to_auto_retry']===false,'no retry');
foreach (['2026-02-30 11:00:00','bad'] as $bad){try{A::classify($running,$bad,$now);throw new RuntimeException('accepted invalid time');}catch(InvalidArgumentException $e){}}
try{A::classify($running,'2026-10-26 12:01:00',$now);throw new RuntimeException('accepted future');}catch(DomainException $e){}
echo "PASS offline recovery triage v350\n";
