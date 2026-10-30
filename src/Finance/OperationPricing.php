<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

/** Pure, side-effect-free pricing contract. All money is integer USD cents. */
final class OperationPricing {
    public static function quote(string $serviceId, array $components, int $marginBps = 7000, int $variableFeeBps = 0, int $fixedFeeCents = 0): array {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $serviceId)) throw new \InvalidArgumentException('Invalid service');
        if ($marginBps < 0 || $marginBps >= 10000 || $variableFeeBps < 0 || $variableFeeBps >= 10000 || $marginBps + $variableFeeBps >= 10000 || $fixedFeeCents < 0) throw new \InvalidArgumentException('Invalid margin or fee');
        if (!$components) throw new \InvalidArgumentException('No cost estimate');
        $cost = 0;
        foreach ($components as $c) {
            if (!is_array($c) || !isset($c['provider'], $c['cost_cents'], $c['status'])) throw new \InvalidArgumentException('Incomplete provider estimate');
            if (!is_int($c['cost_cents']) || $c['cost_cents'] < 0 || !in_array($c['status'], ['VERIFIED','DEMO'], true)) throw new \InvalidArgumentException('Unverified or invalid cost');
            if ($c['status'] !== 'VERIFIED') throw new \DomainException('Demo cost cannot be quoted for payment');
            if ($cost > PHP_INT_MAX - $c['cost_cents']) throw new \OverflowException('Cost overflow');
            $cost += $c['cost_cents'];
        }
        $denominator = 10000 - $marginBps - $variableFeeBps;
        if ($cost > PHP_INT_MAX - $fixedFeeCents) throw new \OverflowException('Price overflow');
        $base = $cost + $fixedFeeCents;
        if ($base > intdiv(PHP_INT_MAX, 10000)) throw new \OverflowException('Price overflow');
        $numerator = $base * 10000;
        $price = intdiv($numerator, $denominator) + (intdiv($numerator, $denominator) * $denominator < $numerator ? 1 : 0);
        // The continuous formula is a lower bound: rounding the provider fee up
        // to whole cents may otherwise reduce the realized margin below target.
        // Starting at that bound and testing each cent returns the first valid price.
        do {
            // Keep integer products used in fees and margin comparisons exact.
            if ($price > intdiv(PHP_INT_MAX - 9999, 10000)) throw new \OverflowException('Price overflow');
            $fee = intdiv($price * $variableFeeBps + 9999, 10000) + $fixedFeeCents;
            $profit = $price - $cost - $fee;
            $meetsMargin = $price === 0 || $profit * 10000 >= $price * $marginBps;
            if (!$meetsMargin) $price++;
        } while (!$meetsMargin);
        return ['service_id'=>$serviceId,'currency'=>'USD','estimated_cost_cents'=>$cost,'client_price_cents'=>$price,'estimated_fee_cents'=>$fee,'estimated_profit_cents'=>$profit,'margin_bps'=>$price > 0 ? intdiv($profit*10000,$price) : null,'price_status'=>'ESTIMATE_VERIFIED_INPUTS','components'=>$components];
    }
    public static function quota(?int $remaining, string $source, ?string $checkedAt): array {
        if ($remaining !== null && $remaining < 0) throw new \InvalidArgumentException('Negative quota');
        if ($remaining === null) return ['remaining'=>null,'state'=>'UNKNOWN','source'=>$source,'checked_at'=>$checkedAt];
        if ($source === '' || $checkedAt === null) throw new \InvalidArgumentException('Known quota requires provenance');
        return ['remaining'=>$remaining,'state'=>'KNOWN','source'=>$source,'checked_at'=>$checkedAt];
    }
}
