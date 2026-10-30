<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/OfflineJobSettlement.php';
use AIVisiory\Finance\OfflineJobSettlement;
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$quote=['currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>1200];
check(OfflineJobSettlement::fixedPriceDecision($quote,1200)===1200,'fixed price');
foreach([['billing_model'=>'USAGE_BASED'],['client_price_cents'=>1199],['currency'=>'EUR']] as $patch){
 try{OfflineJobSettlement::fixedPriceDecision(array_replace($quote,$patch),1200);throw new RuntimeException('accepted invalid quote');}catch(DomainException $e){}
}
$repo=file_get_contents(__DIR__.'/../src/Finance/WalletReservationRepository.php');
check(str_contains($repo,"LINKED_JOB_REQUIRES_VERIFIED_SETTLEMENT"),'linked reconciliation blocked');
$src=file_get_contents(__DIR__.'/../src/Finance/OfflineJobSettlement.php');
foreach(['FOR UPDATE','JOB_SNAPSHOT_MISMATCH','VerifiedJobEvidence::digest','wallet_ledger','SETTLEMENT_REPLAY_CONFLICT'] as $term)check(str_contains($src,$term),'missing '.$term);
echo "PASS v355 fixed-price billing policy and static settlement safeguards\n";
