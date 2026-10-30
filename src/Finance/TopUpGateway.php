<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

/** Trusted server-side adapter. Browser data and redirect parameters are never receipts. */
interface TopUpGateway {
 public function capturedPayment(string $orderId): array;
}

final class DisabledTopUpGateway implements TopUpGateway {
 public function capturedPayment(string $orderId): array {
  throw new \DomainException('PAYMENTS_NOT_CONNECTED');
 }
}
