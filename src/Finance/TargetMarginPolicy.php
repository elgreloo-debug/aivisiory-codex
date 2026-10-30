<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

/** Estimate-only margin arithmetic; it cannot authorize a customer charge. */
final class TargetMarginPolicy {
 public static function calculate(int $estimatedCostMicroUsd,int $clientPriceCents,int $targetMarginBps=7000):array {
  if($estimatedCostMicroUsd<0||$estimatedCostMicroUsd>900000000000000||$clientPriceCents<1||$clientPriceCents>100000000||$targetMarginBps<0||$targetMarginBps>=10000)throw new \InvalidArgumentException('INVALID_MARGIN_INPUT');
  $denominator=10000-$targetMarginBps;
  $minimumPriceCents=intdiv($estimatedCostMicroUsd,$denominator)+(($estimatedCostMicroUsd%$denominator)!==0?1:0);
  $revenueMicroUsd=$clientPriceCents*10000;
  $marginBps=$revenueMicroUsd>0?intdiv(($revenueMicroUsd-$estimatedCostMicroUsd)*10000,$revenueMicroUsd):null;
  return [
   'status'=>'ESTIMATE_ONLY','estimated_cost_microusd'=>$estimatedCostMicroUsd,
   'client_price_cents'=>$clientPriceCents,'estimated_margin_bps'=>$marginBps,
   'target_margin_bps'=>$targetMarginBps,'target_met'=>$marginBps!==null&&$marginBps>=$targetMarginBps,
   'minimum_price_cents_for_target'=>$minimumPriceCents,
   'product_target_70_percent'=>$targetMarginBps===7000,
   'can_confirm'=>false,'can_reserve'=>false,'can_charge'=>false,
   'note'=>'Uses estimated provider cost only; not an approved customer price or verified margin.',
  ];
 }
}
