<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/ConfirmedJobReservation.php';
use AIVisiory\Finance\JobBillingPolicy;
foreach ([0,'0',1,'1','199',PHP_INT_MAX] as $v) {
 $actual=JobBillingPolicy::parseDatabaseNonnegativeCents($v);
 if($actual!==(int)$v)throw new RuntimeException('valid wallet balance rejected');
}
foreach (['00','01','0.00','199.99','1e3',-1,'-0',1.5,null,[],true,(string)PHP_INT_MAX.'0'] as $v) {
 try {JobBillingPolicy::parseDatabaseNonnegativeCents($v);throw new RuntimeException('invalid balance accepted');}
 catch(DomainException $e){if($e->getMessage()!=='INVALID_DATABASE_CENTS')throw $e;}
}
$src=file_get_contents(__DIR__.'/../src/Finance/ConfirmedJobReservation.php');
foreach (["JobBillingPolicy::parseDatabaseCents(\$op['quote_cents'])", "JobBillingPolicy::parseDatabaseNonnegativeCents(\$wallet['available_cents'])", "JobBillingPolicy::parseDatabaseCents(\$job['user_id'])", "JobBillingPolicy::parseDatabaseCents(\$job['project_id'])", "JOB_SCOPE_MISMATCH"] as $needle) {
 if(!str_contains($src,$needle))throw new RuntimeException('missing strict DB boundary '.$needle);
}
foreach (["(int)\$op['quote_cents']", "(int)\$wallet['available_cents']"] as $needle) {
 if(str_contains($src,$needle))throw new RuntimeException('lossy cast remains '.$needle);
}
echo "PASS atomic reservation amount parsing v389\n";
