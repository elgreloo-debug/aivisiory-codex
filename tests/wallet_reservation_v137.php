<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletReservationRepository.php';
use AIVisiory\Finance\WalletReservationRepository as R;
$ref=new ReflectionClass(R::class);
assert($ref->hasMethod('reserve')&&$ref->hasMethod('cancel'));
$src=file_get_contents(__DIR__.'/../src/Finance/WalletReservationRepository.php');
foreach(['FOR UPDATE','beginTransaction','rollBack','IDEMPOTENCY_CONFLICT','INSUFFICIENT_FUNDS','wallet_ledger','CANNOT_CANCEL_OPERATION'] as $token)assert(str_contains($src,$token));
assert(!str_contains($src,'curl_exec'));
echo "Wallet reservation repository v137 contract passed (no MySQL runtime)\n";
