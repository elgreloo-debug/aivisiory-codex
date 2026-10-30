<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletReservationRepository.php';
use AIVisiory\Finance\WalletReservationRepository as R;
use AIVisiory\Finance\WalletWorkflow as W;
foreach(['reserve','cancel','start','settle','flagForReview'] as $method) assert(method_exists(R::class,$method));
assert(W::settle(1000,600)===['charged_cents'=>600,'released_cents'=>400]);
assert(W::settle(1000,0)===['charged_cents'=>0,'released_cents'=>1000]);
try {W::settle(1000,1001);assert(false);} catch(DomainException $e){assert($e->getMessage()==='CHARGE_EXCEEDS_RESERVATION');}
$source=file_get_contents(__DIR__.'/../src/Finance/WalletReservationRepository.php');
foreach(['FOR UPDATE','CHARGE_AND_RELEASE','SETTLEMENT_REPLAY_CONFLICT','REVIEW_REQUIRED','OPERATION_NOT_DISPATCHABLE','CHARGE_EXCEEDS_QUOTE'] as $term)assert(str_contains($source,$term));
assert(!str_contains($source,'curl_exec'));
echo "Wallet settlement v140 contract passed (no MySQL runtime)\n";
