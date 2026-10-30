<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit as Audit;
$op=['id'=>7,'state'=>'CHARGED','quote_cents'=>1000,'reserved_cents'=>0,'charged_cents'=>600];
$events=[['operation_id'=>7,'event_key'=>'reserve:7','event_type'=>'RESERVE','available_delta_cents'=>-1000,'reserved_delta_cents'=>1000],['operation_id'=>7,'event_key'=>'settle:7','event_type'=>'CHARGE_AND_RELEASE','available_delta_cents'=>400,'reserved_delta_cents'=>-1000]];
$checks=0;
function check260(bool $condition):void {global $checks; $checks++; if (!$condition) throw new RuntimeException('CHECK_FAILED_'.$checks);}
check260(Audit::verifyOperation($op,$events)['ok']);
foreach (['garbage','1000.5','9223372036854775808'] as $bad) { $copy=$op; $copy['quote_cents']=$bad; check260(!Audit::verifyOperation($copy,$events)['ok']); }
$bad=$events;$bad[0]['available_delta_cents']='invalid';check260(!Audit::verifyOperation($op,$bad)['ok']);
$bad=$events;$bad[0]['reserved_delta_cents']='9223372036854775808';check260(!Audit::verifyOperation($op,$bad)['ok']);
$bad=$events;$bad[0]['reserved_delta_cents']=PHP_INT_MAX;$bad[]=['operation_id'=>7,'event_key'=>'other','event_type'=>'RESERVE','available_delta_cents'=>0,'reserved_delta_cents'=>1001];check260(in_array('LEDGER_SUM_OVERFLOW',Audit::verifyOperation($op,$bad)['issues'],true));
echo "PASS: $checks strict wallet audit checks\n";
