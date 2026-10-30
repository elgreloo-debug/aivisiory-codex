<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit as Audit;
$n=0;
function assert438(bool $condition,string $message):void {global $n;$n++;if(!$condition)throw new RuntimeException($message);}
$op=['id'=>42,'state'=>'RESERVED','quote_cents'=>100,'reserved_cents'=>100,'charged_cents'=>0];
$e=['operation_id'=>42,'event_key'=>'reserve:42','event_type'=>'RESERVE','available_delta_cents'=>-100,'reserved_delta_cents'=>100];
assert438(Audit::verifyOperation($op,[$e])['ok'],'baseline valid');
foreach (["reserve:42\n","reserve:42\r","reserve:42\0","reserve:42\t"] as $key) {
 $bad=$e;$bad['event_key']=$key;
 $result=Audit::verifyOperation($op,[$bad]);
 assert438(!$result['ok'] && in_array('INVALID_LEDGER_EVENT_KEY',$result['issues'],true),'control character rejected');
}
foreach (['operation_id','available_delta_cents','reserved_delta_cents'] as $field) {
 foreach ([true,1.2,'1e2','999999999999999999999999999999'] as $value) {
  $bad=$e;$bad[$field]=$value;
  assert438(in_array('INVALID_NUMERIC_FIELD',Audit::verifyOperation($op,[$bad])['issues'],true),'reject invalid ledger numeric '.$field);
 }
}
foreach (['id','quote_cents','reserved_cents','charged_cents'] as $field) {
 $bad=$op;$bad[$field]='100.0';
 assert438(in_array('INVALID_NUMERIC_FIELD',Audit::verifyOperation($bad,[$e])['issues'],true),'reject invalid operation numeric '.$field);
}
assert438(in_array('FOREIGN_LEDGER_EVENT',Audit::verifyOperation($op,[array_replace($e,['operation_id'=>43])])['issues'],true),'cross-operation event rejected');
echo "PASS autonomous security finance v438: $n assertions\n";
