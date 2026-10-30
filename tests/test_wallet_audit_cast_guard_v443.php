<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit;
$op=['id'=>7,'state'=>'RESERVED','quote_cents'=>100,'reserved_cents'=>100,'charged_cents'=>0];
$event=['operation_id'=>7,'event_key'=>'reserve:7','event_type'=>'RESERVE','available_delta_cents'=>-100,'reserved_delta_cents'=>100];
$n=0;
foreach (['100.5','1e2','abc',false,null,[],PHP_INT_MAX.'0'] as $bad) {
 $o=$op;$o['reserved_cents']=$bad;
 $r=WalletIntegrityAudit::verifyOperation($o,[$event]);
 if ($r['ok'] || !in_array('INVALID_NUMERIC_FIELD',$r['issues'],true)) throw new RuntimeException('Malformed operation accepted');
 $n++;
}
foreach (['100.5','1e2','abc',false,null,[],PHP_INT_MAX.'0'] as $bad) {
 $e=$event;$e['reserved_delta_cents']=$bad;
 $r=WalletIntegrityAudit::verifyOperation($op,[$e]);
 if ($r['ok'] || !in_array('INVALID_NUMERIC_FIELD',$r['issues'],true)) throw new RuntimeException('Malformed ledger accepted');
 $n++;
}
$source=file_get_contents(__DIR__.'/../src/Finance/WalletIntegrityAudit.php');
if(!str_contains($source,'if (!self::integerField($rawReserved))') || !str_contains($source,'$amount=(int)$rawReserved;')) throw new RuntimeException('Missing safe inspect validation');
$n++;
echo "PASS wallet cast guard v443: $n assertions\n";
