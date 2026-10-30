<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/JobBillingPolicy.php';
use AIVisiory\Finance\JobBillingPolicy;
foreach ([1,250,'1','250',(string)PHP_INT_MAX] as $value) {
 $expected=(int)$value;
 if(JobBillingPolicy::parseDatabaseCents($value)!==$expected)throw new RuntimeException('Valid cents rejected');
}
foreach ([0,-1,'0','00','0250','250.00','2e2',' 250','250 ',250.0,true,null,[],(string)PHP_INT_MAX.'0'] as $value) {
 try {JobBillingPolicy::parseDatabaseCents($value);throw new RuntimeException('Invalid cents accepted: '.var_export($value,true));}
 catch (DomainException $e) {if($e->getMessage()!=='INVALID_DATABASE_CENTS')throw $e;}
}
$source=file_get_contents(__DIR__.'/../src/Finance/OfflineJobBillingLink.php');
if(!str_contains($source,'JobBillingPolicy::parseDatabaseCents($operation[\'quote_cents\'])'))throw new RuntimeException('Billing link does not use strict parser');
echo "PASS strict database cents v388\n";
