<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
require_once __DIR__.'/../src/Finance/WalletWorkflow.php';
use AIVisiory\Finance\WalletIntegrityAudit as Audit;
use AIVisiory\Finance\WalletWorkflow as Wallet;
$n=0;
function ck437(bool $ok,string $label):void {global $n; $n++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
$op=['id'=>17,'state'=>'RESERVED','quote_cents'=>150,'reserved_cents'=>150,'charged_cents'=>0];
$event=['operation_id'=>17,'event_key'=>'reserve:17','event_type'=>'RESERVE','available_delta_cents'=>-150,'reserved_delta_cents'=>150];
ck437(Audit::verifyOperation($op,[$event])['ok'],'valid reservation');
foreach(['id'=>'17.0','quote_cents'=>'150.0','reserved_cents'=>'150e0','charged_cents'=>false] as $field=>$value){$bad=$op;$bad[$field]=$value;ck437(!Audit::verifyOperation($bad,[$event])['ok'],'invalid operation '.$field);}
foreach(['operation_id'=>'17.0','available_delta_cents'=>'-150.0','reserved_delta_cents'=>'150e0','event_key'=>"reserve:17\n",'event_type'=>'CREDIT'] as $field=>$value){$bad=$event;$bad[$field]=$value;ck437(!Audit::verifyOperation($op,[$bad])['ok'],'invalid event '.$field);}
ck437(!Audit::verifyOperation($op,[$event,$event])['ok'],'duplicate event');
ck437(!Audit::verifyOperation($op,[])['ok'],'missing event');
ck437(!Audit::verifyOperation($op,[$event,['operation_id'=>18,'event_key'=>'x','event_type'=>'RESERVE','available_delta_cents'=>0,'reserved_delta_cents'=>0]])['ok'],'foreign event');
ck437(Wallet::reserve(150,150)['available_cents']===0,'exact full reserve');
ck437(Wallet::settle(150,0)['released_cents']===150,'zero charge releases all');
ck437(Wallet::settle(150,150)['charged_cents']===150,'full charge');
$source=file_get_contents(__DIR__.'/../src/Finance/WalletIntegrityAudit.php');
ck437(str_contains($source,"integerField(\$wallet['reserved_cents']??null)"),'wallet amount strictly validated before integer cast');
echo "PASS autonomous finance regression v437: $n assertions\n";
