<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/ConfirmedJobReservation.php';
$src=file_get_contents(__DIR__.'/../src/Finance/ConfirmedJobReservation.php');
foreach(['beginTransaction()','rollBack()','commit()','FOR UPDATE','wallet_accounts','billable_operations','wallet_ledger','offline_job_billing_links','QuoteConfirmation::verify','JobBillingPolicy::assertBinding','IDEMPOTENCY_CONFLICT'] as $needle){if(!str_contains($src,$needle))throw new RuntimeException('MISSING_ATOMIC_GUARD: '.$needle);}
if(str_contains($src,'WalletReservationRepository::reserve(')||str_contains($src,'OfflineJobBillingLink::attach('))throw new RuntimeException('SPLIT_TRANSACTION_REGRESSION');
$quote=['service_id'=>'seo_audit','currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>199];
$t=AIVisiory\Finance\QuoteConfirmation::issue(1,2,'job-abc',$quote,2000,str_repeat('x',32));
AIVisiory\Finance\QuoteConfirmation::verify($t,1,2,'job-abc',$quote,1999,str_repeat('x',32));
echo "PASS atomic reservation v362 (static transaction guards and signed quote)\n";
