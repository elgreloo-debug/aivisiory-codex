<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletReservationRepository.php';
use AIVisiory\Finance\WalletReservationRepository;
$r=new ReflectionClass(WalletReservationRepository::class);
if(!$r->hasMethod('settle')||!$r->hasMethod('cancel'))throw new RuntimeException('missing operations');
$source=file_get_contents(__DIR__.'/../src/Finance/WalletReservationRepository.php');
foreach(['LINKED_JOB_REQUIRES_VERIFIED_SETTLEMENT','LINKED_JOB_CANCELLATION_UNSAFE','offline_job_billing_links','FOR UPDATE'] as $required){
 if(strpos($source,$required)===false)throw new RuntimeException('missing guard: '.$required);
}
echo "PASS linked wallet guards v353 (static and validation only)\n";
