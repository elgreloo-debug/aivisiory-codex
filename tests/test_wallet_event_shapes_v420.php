<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit;
$op=['id'=>91,'state'=>'CHARGED','quote_cents'=>100,'reserved_cents'=>0,'charged_cents'=>70];
$events=[['operation_id'=>91,'event_key'=>'reserve:91','event_type'=>'RESERVE','available_delta_cents'=>-100,'reserved_delta_cents'=>100],['operation_id'=>91,'event_key'=>'settle:91','event_type'=>'CHARGE_AND_RELEASE','available_delta_cents'=>30,'reserved_delta_cents'=>-100]];
function verify420(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
verify420(WalletIntegrityAudit::verifyOperation($op,$events)['ok'],'baseline');
$cases=[];
$x=$events;$x[]=null;$cases['null event']=$x;
$x=$events;$x[]='unexpected';$cases['string event']=$x;
$x=$events;$x[1]['event_key']=['settle:91'];$cases['array key']=$x;
$x=$events;$x[1]['event_key']=str_repeat('x',129);$cases['oversized key']=$x;
$x=$events;$x[1]['event_type']=['CHARGE_AND_RELEASE'];$cases['array type']=$x;
$x=$events;$x[1]['event_key']=null;$cases['null key']=$x;
$x=$events;$x[1]['event_type']=null;$cases['null type']=$x;
foreach($cases as $name=>$candidate){$result=WalletIntegrityAudit::verifyOperation($op,$candidate);verify420(!$result['ok'],$name.' must reject');verify420(count($result['issues'])>0,$name.' must explain');}
echo "PASS wallet ledger malformed event shape cases: ".count($cases)."\n";
