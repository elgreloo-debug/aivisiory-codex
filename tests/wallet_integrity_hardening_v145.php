<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit as Audit;
function check145(bool $pass,string $case):void{if(!$pass)throw new RuntimeException($case);}
$op=['id'=>17,'state'=>'CHARGED','quote_cents'=>1000,'reserved_cents'=>0,'charged_cents'=>700];
$base=[['operation_id'=>17,'event_key'=>'reserve:17','event_type'=>'RESERVE','available_delta_cents'=>-1000,'reserved_delta_cents'=>1000],['operation_id'=>17,'event_key'=>'settle:17','event_type'=>'CHARGE_AND_RELEASE','available_delta_cents'=>300,'reserved_delta_cents'=>-1000]];
check145(Audit::verifyOperation($op,$base)['ok'],'valid ledger');
$wrong=$base;$wrong[0]['event_key']='reserve:99';check145(!Audit::verifyOperation($op,$wrong)['ok'],'wrong reserve key');
$wrong=$base;$wrong[1]['event_key']='reconcile:99';check145(!Audit::verifyOperation($op,$wrong)['ok'],'wrong settlement key');
$wrong=$base;$wrong[1]['event_type']='RELEASE';check145(!Audit::verifyOperation($op,$wrong)['ok'],'incorrect cancellation');
$wrong=$base;$wrong[1]['available_delta_cents']=400;check145(!Audit::verifyOperation($op,$wrong)['ok'],'incorrect release');
$wrong=$base;$wrong[1]['event_key']='reconcile:17';check145(Audit::verifyOperation($op,$wrong)['ok'],'valid reconciliation');
$wrong=$base;$wrong[]=$base[1];check145(!Audit::verifyOperation($op,$wrong)['ok'],'duplicate charge');
echo "PASS: 7 wallet integrity hardening fixtures\n";
