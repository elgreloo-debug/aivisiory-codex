<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit as Audit;
function assert144(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);}
$op=['id'=>7,'state'=>'CHARGED','quote_cents'=>1000,'reserved_cents'=>0,'charged_cents'=>600];
$events=[['operation_id'=>7,'event_key'=>'reserve:7','event_type'=>'RESERVE','available_delta_cents'=>-1000,'reserved_delta_cents'=>1000],['operation_id'=>7,'event_key'=>'settle:7','event_type'=>'CHARGE_AND_RELEASE','available_delta_cents'=>400,'reserved_delta_cents'=>-1000]];
assert144(Audit::verifyOperation($op,$events)['ok'],'valid charged operation');
assert144(!Audit::verifyOperation($op,[$events[0]])['ok'],'missing settlement');
assert144(!Audit::verifyOperation($op,[$events[0],$events[1],$events[1]])['ok'],'duplicate settlement');
$bad=$events;$bad[1]['available_delta_cents']=500;assert144(!Audit::verifyOperation($op,$bad)['ok'],'incorrect refund');
$open=['id'=>7,'state'=>'REVIEW_REQUIRED','quote_cents'=>1000,'reserved_cents'=>1000,'charged_cents'=>0];assert144(Audit::verifyOperation($open,[$events[0]])['ok'],'uncertain operation must retain reserve');
echo "PASS: 5 wallet integrity fixtures\n";
