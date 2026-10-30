<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Seo\FactorEvidence;
use AIVisiory\Finance\WalletIntegrityAudit;
function check419(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$base=['source'=>'HTML_ONLY','on_page'=>['h1_count'=>1],'content_structure'=>['heading_level_jumps'=>[]]];
$factor=static fn(array $v):array=>FactorEvidence::fromSignals($v)['factors']['B04'];
check419($factor($base)['status']==='OBSERVED','valid empty jump list');
$withoutCounts=$base;unset($withoutCounts['on_page']);
check419($factor($withoutCounts)['status']==='NOT_MEASURED','missing heading count must not pass');
$base['content_structure']['heading_level_jumps']=[['from'=>1,'to'=>3]];
check419($factor($base)['status']==='NEEDS_REVIEW','valid skip');
foreach ([['from'=>2,'to'=>3],['from'=>6,'to'=>8],['from'=>'1','to'=>3],['from'=>0,'to'=>4],['from'=>3,'to'=>1],['bad'=>'data']] as $bad){
 $base['content_structure']['heading_level_jumps']=[$bad];
 check419($factor($base)['status']==='NOT_MEASURED','reject invalid heading jump '.json_encode($bad));
}
$base['content_structure']['heading_level_jumps']=['unexpected'=>'shape'];
check419($factor($base)['status']==='NOT_MEASURED','reject non-list heading jumps');
$op=['id'=>91,'state'=>'CHARGED','quote_cents'=>100,'reserved_cents'=>0,'charged_cents'=>70];
$events=[['operation_id'=>91,'event_key'=>'reserve:91','event_type'=>'RESERVE','available_delta_cents'=>-100,'reserved_delta_cents'=>100],['operation_id'=>91,'event_key'=>'settle:91','event_type'=>'CHARGE_AND_RELEASE','available_delta_cents'=>30,'reserved_delta_cents'=>-100]];
check419(WalletIntegrityAudit::verifyOperation($op,$events)['ok'],'baseline settlement');
$cases=[];
$v=$events;$v[0]['available_delta_cents']=-99;$cases['reserve mismatch']=$v;
$v=$events;$v[1]['event_key']='settle:92';$cases['wrong settlement key']=$v;
$v=$events;$v[1]['event_type']='RELEASE';$cases['wrong resolution type']=$v;
$v=$events;$v[0]['event_key']='';$cases['empty key']=$v;
$v=$events;$v[0]['reserved_delta_cents']=PHP_INT_MAX;$cases['reserve mismatch huge']=$v;
$v=$events;$v[1]['available_delta_cents']='1e3';$cases['nondecimal event']=$v;
$v=$events;$v[1]['event_type']='UNRECOGNIZED';$cases['unknown event']=$v;
foreach($cases as $name=>$candidate){check419(!WalletIntegrityAudit::verifyOperation($op,$candidate)['ok'],'reject '.$name);}
$mut=$op;$mut['state']='RUNNING';check419(!WalletIntegrityAudit::verifyOperation($mut,$events)['ok'],'open state cannot settle');
$mut=$op;$mut['state']='CANCELLED';check419(!WalletIntegrityAudit::verifyOperation($mut,$events)['ok'],'cancel state cannot charge');
echo "PASS heading evidence and wallet adversarial boundaries v419\n";
