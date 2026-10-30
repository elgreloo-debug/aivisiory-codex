<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$op=['id'=>91,'state'=>'CHARGED','quote_cents'=>100,'reserved_cents'=>0,'charged_cents'=>70];
$events=[['operation_id'=>91,'event_key'=>'reserve:91','event_type'=>'RESERVE','available_delta_cents'=>-100,'reserved_delta_cents'=>100],['operation_id'=>91,'event_key'=>'settle:91','event_type'=>'CHARGE_AND_RELEASE','available_delta_cents'=>30,'reserved_delta_cents'=>-100]];
check(WalletIntegrityAudit::verifyOperation($op,$events)['ok'],'valid settlement');
$mut=$events;$mut[1]['event_key']='settle:91';$mut[]=$mut[1];
check(!WalletIntegrityAudit::verifyOperation($op,$mut)['ok'],'duplicate settlement');
$mut=$events;$mut[1]['operation_id']=92;
check(!WalletIntegrityAudit::verifyOperation($op,$mut)['ok'],'foreign ledger event');
$mut=$events;$mut[1]['available_delta_cents']=31;
check(!WalletIntegrityAudit::verifyOperation($op,$mut)['ok'],'mismatched settlement');
$mut=$events;$mut[1]['reserved_delta_cents']=-99;
check(!WalletIntegrityAudit::verifyOperation($op,$mut)['ok'],'unbalanced reserve');
$mut=$op;$mut['charged_cents']=101;
check(!WalletIntegrityAudit::verifyOperation($mut,$events)['ok'],'overcharge');
$mut=$op;$mut['quote_cents']='1e2';
check(!WalletIntegrityAudit::verifyOperation($mut,$events)['ok'],'scientific numeric input');
$mut=$events;$mut[0]['available_delta_cents']='-1e2';
check(!WalletIntegrityAudit::verifyOperation($op,$mut)['ok'],'scientific ledger input');
echo "PASS adversarial wallet audit v418\n";
