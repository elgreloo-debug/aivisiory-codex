<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/OfflineJobRecovery.php';
use AIVisiory\Finance\OfflineJobRecovery;
$cases=[
 ['SUCCEEDED','RUNNING','VERIFY_AND_SETTLE'],['FAILED','RUNNING','RELEASE_FAILED_JOB'],
 ['REJECTED','RESERVED','RELEASE_FAILED_JOB'],['RUNNING','RUNNING','MANUAL_REVIEW'],
 ['VALIDATED','RESERVED','MANUAL_REVIEW'],['SUCCEEDED','CHARGED','ALREADY_CHARGED'],
 ['FAILED','CANCELLED','ALREADY_RELEASED'],['FAILED','REVIEW_REQUIRED','MANUAL_REVIEW']
];
foreach($cases as [$job,$op,$want]){if(OfflineJobRecovery::decide($job,$op)!==$want)throw new RuntimeException("Incorrect decision $job/$op");}
$src=file_get_contents(__DIR__.'/../src/Finance/OfflineJobRecovery.php');
foreach(['FOR UPDATE','beginTransaction','rollBack','wallet_ledger','JOB_NOT_TERMINALLY_FAILED','reserved_cents>=?','OfflineJobSettlement::settle'] as $token)if(!str_contains($src,$token))throw new RuntimeException('Missing safety boundary: '.$token);
echo "PASS: 8 recovery decisions + static transaction guards\n";
