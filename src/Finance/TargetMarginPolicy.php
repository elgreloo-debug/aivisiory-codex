<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

/** Estimate-only margin arithmetic; it cannot authorize a customer charge. */
final class TargetMarginPolicy {
 // One blended processing cost for all retail prices, never a checkout surcharge.
 // Include fixed fees in the aggregate rate once, not once per wallet operation.
 public static function serviceFloor(int $costMicroUsd,mixed $processingBps):int {
  if(!is_int($processingBps)||$processingBps<0||$processingBps>=3000)
   throw new \DomainException('INVALID_PROCESSING_RATE');
  return self::demoAtTarget($costMicroUsd,7000+$processingBps)['minimum_price_cents_for_target'];
 }
 public static function calculate(int $estimatedCostMicroUsd,int $clientPriceCents,int $targetMarginBps=7000):array {
  if($clientPriceCents<1||$clientPriceCents>100000000)throw new \InvalidArgumentException('INVALID_MARGIN_INPUT');
  return self::estimate($estimatedCostMicroUsd,$clientPriceCents,$targetMarginBps);
 }
 public static function demoAtTarget(int $cost,int $target):array {
  return self::estimate($cost,null,$target);
 }
 public static function marginBps(int $estimatedCostMicroUsd,int $clientPriceCents):?int {
  if($estimatedCostMicroUsd<0||$clientPriceCents<0)throw new \InvalidArgumentException('INVALID_MARGIN_INPUT');
  // One cent is 10,000 micro-USD. Divide first to avoid overflow and
  // round the margin down, including a loss smaller than one basis point.
  return $clientPriceCents===0?null:10000-intdiv($estimatedCostMicroUsd,$clientPriceCents)
      -(($estimatedCostMicroUsd%$clientPriceCents)!==0?1:0);
 }
 private static function estimate(int $estimatedCostMicroUsd,?int $clientPriceCents,int $targetMarginBps):array {
  if($estimatedCostMicroUsd<0||$estimatedCostMicroUsd>900000000000000||$targetMarginBps<0||$targetMarginBps>=10000)
   throw new \InvalidArgumentException('INVALID_MARGIN_INPUT');
  $denominator=10000-$targetMarginBps;
  $minimumPriceCents=intdiv($estimatedCostMicroUsd,$denominator)+(($estimatedCostMicroUsd%$denominator)!==0?1:0);
  $clientPriceCents??=$minimumPriceCents;
  $marginBps=self::marginBps($estimatedCostMicroUsd,$clientPriceCents);
  return [
   'status'=>'ESTIMATE_ONLY','estimated_cost_microusd'=>$estimatedCostMicroUsd,
   'client_price_cents'=>$clientPriceCents,'estimated_margin_bps'=>$marginBps,
   'target_margin_bps'=>$targetMarginBps,'target_met'=>$marginBps===null?null:$clientPriceCents>=$minimumPriceCents,
   'minimum_price_cents_for_target'=>$minimumPriceCents,
   'product_target_70_percent'=>$targetMarginBps===7000,
   'can_confirm'=>false,'can_reserve'=>false,'can_charge'=>false,
   'note'=>'Uses estimated provider cost only; not an approved customer price or verified margin.',
  ];
 }
}
