<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit as Audit;
$op=['id'=>17,'state'=>'CHARGED','quote_cents'=>1000,'reserved_cents'=>0,'charged_cents'=>600];
$event=static fn(string $key,string $type,int $a,int $r)=>['operation_id'=>17,'event_key'=>$key,
    'event_type'=>$type,'available_delta_cents'=>$a,'reserved_delta_cents'=>$r];
$reserve=$event('reserve:17','RESERVE',-1000,1000);
$settle=$event('settle:17','CHARGE_AND_RELEASE',400,-1000);
$refund=$event('refund:17:0123456789abcdef','REFUND',200,0);
$rest=$event('refund:17:fedcba9876543210','REFUND',400,0);
if(!Audit::verifyOperation($op,[$reserve,$settle,$refund,$rest])['ok']) throw new LogicException('valid refunds rejected');
$cases=[
    'settlement before reservation'=>[$settle,$reserve],
    'refund before charge'=>[$reserve,$refund,$settle],
    'missing refund identifier'=>[$reserve,$settle,['event_key'=>'refund:17:']+$refund],
    'foreign refund'=>[$reserve,$settle,['event_key'=>'refund:170:0123456789abcdef']+$refund],
    'sum exceeds charge'=>[$reserve,$settle,$refund,['available_delta_cents'=>401]+$rest],
    'refund sum exceeds integer range'=>[$reserve,$settle,$refund,['available_delta_cents'=>PHP_INT_MAX]+$rest],
];
$missed=[];
foreach($cases as $name=>$rows) if(Audit::verifyOperation($op,$rows)['ok'])$missed[]=$name;
if($missed)throw new LogicException(implode(', ',$missed));
echo "PASS wallet event order and refund consistency, 7 cases\n";
