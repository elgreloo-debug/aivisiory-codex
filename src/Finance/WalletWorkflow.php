<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Domain state machine only. Persistence must lock wallet + operation rows in one DB transaction. */
final class WalletWorkflow {
    private const NEXT = [
        'QUOTED'=>['CONFIRMED','CANCELLED'],
        'CONFIRMED'=>['RESERVED','CANCELLED'],
        'RESERVED'=>['RUNNING','CANCELLED'],
        'RUNNING'=>['SETTLED','FAILED'],
        'SETTLED'=>['CHARGED'],
        'CHARGED'=>['CLOSED'],
        'FAILED'=>['CLOSED'],
        'CANCELLED'=>['CLOSED'],
        'CLOSED'=>[]
    ];
    public static function transition(string $from, string $to): string {
        if (!isset(self::NEXT[$from]) || !in_array($to,self::NEXT[$from],true)) throw new \DomainException('INVALID_OPERATION_TRANSITION');
        return $to;
    }
    public static function reserve(int $availableCents, int $quoteCents): array {
        if ($availableCents < 0 || $quoteCents <= 0) throw new \InvalidArgumentException('INVALID_AMOUNT');
        if ($quoteCents > $availableCents) throw new \DomainException('INSUFFICIENT_FUNDS');
        return ['available_cents'=>$availableCents-$quoteCents,'reserved_cents'=>$quoteCents];
    }
    public static function settle(int $reservedCents, int $actualChargeCents): array {
        if ($reservedCents <= 0 || $actualChargeCents < 0 || $actualChargeCents > $reservedCents) throw new \DomainException('CHARGE_EXCEEDS_RESERVATION');
        return ['charged_cents'=>$actualChargeCents,'released_cents'=>$reservedCents-$actualChargeCents];
    }
    public static function assertCurrency(string $currency): void {
        if ($currency !== 'USD') throw new \DomainException('UNSUPPORTED_CURRENCY');
    }
}
