<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

require_once __DIR__.'/DemoQuote.php';

/** Counterfactual only. Never post a payment or approve a refund from browser input. */
final class PartialQuote
{
    public static function preview(int $urls,array $services,array $catalogue,array $overrides,array $failed):array
    {
        return self::withScenario($urls,$services,$catalogue,$overrides,$failed)['partial_scenario'];
    }

    public static function withScenario(int $urls,array $services,array $catalogue,array $overrides,array $failed):array
    {
        $quote=DemoQuote::calculate($urls,$services,$catalogue,$overrides);
        if(array_diff_key($failed,array_flip($services)))throw new \InvalidArgumentException('UNKNOWN_SERVICE');
        $cost=0;
        $remaining=[];
        foreach($quote['items'] as $item){
            $id=$item['service_id'];
            $n=array_key_exists($id,$failed)?$failed[$id]:0;
            if(!is_int($n)||$n<0||$n>$item['units'])throw new \InvalidArgumentException('INVALID_FAILED_COUNT');
            $remaining[$id]=$item['units']-$n;
            $cost+=$item['unit_cost_microusd']*$remaining[$id];
        }
        // Reprice the whole delivered batch once. Rounding each failed row can exceed the original total.
        $price=TargetMarginPolicy::demoAtTarget($cost,$quote['target_margin_bps'])['client_price_cents'];
        // Stress case: the provider billed even failed calls.
        $full=$quote['estimated_cost_microusd'];
        $margin=TargetMarginPolicy::marginBps($full,$price);
        $quote['partial_scenario']=['status'=>'DEMO_NOT_PAYABLE','delivered_units'=>$remaining,'delivered_price_cents'=>$price,
            'price_reduction_cents'=>$quote['estimated_price_cents']-$price,
            'worst_case_margin_bps'=>$margin,'worst_case_loss_microusd'=>max(0,$full-10000*$price),
            'can_charge'=>false,'can_refund'=>false];
        return $quote;
    }
}
