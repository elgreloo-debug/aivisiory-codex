<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/../Finance/FixedJobQuoteRegistry.php';

/**
 * Connects Workbench results to the existing fixed-price quote gate without
 * creating a charge. A persisted local report is never proof of a reservation.
 */
final class BillingPolicy {
 public const VERSION='workbench-billing-gate-v511-commercial-preview';

 public static function describe(string $service):array {
  try {
   $quote=\AIVisiory\Finance\FixedJobQuoteRegistry::commercial($service,__DIR__.'/../../config/verified_fixed_prices.json');
   $secret=(string)getenv('AIVISIORY_QUOTE_SIGNING_SECRET');
   if(strlen($secret)<32)return ['state'=>'BILLING_CONFIGURATION_BLOCKED','billable'=>false,'charged_cents'=>0,'quote'=>null,
    'quote_endpoint'=>'/aivisiory/api/job-billing','required_actions'=>['configure_quote_signing_secret','create_linked_job','request_quote','explicit_confirmation','reserve_before_dispatch','settle_from_actual_cost'],
    'reason'=>'A verified price is present, but quote signing is not configured; no quote or dispatch is allowed.'];
   return ['state'=>'QUOTE_REQUIRED','billable'=>false,'charged_cents'=>0,'quote'=>$quote,
    'quote_endpoint'=>'/aivisiory/api/job-billing','required_actions'=>['create_linked_job','request_quote','explicit_confirmation','reserve_before_dispatch','settle_from_actual_cost'],
    'reason'=>'A verified fixed-price entry exists, but a saved Workbench report is not a quoted or reserved job.'];
  } catch(\DomainException $e) {
   return ['state'=>$e->getMessage()==='INVALID_PRICING_CONFIG'?'BILLING_CONFIGURATION_BLOCKED':'DISABLED_UNPRICED','billable'=>false,'charged_cents'=>0,'quote'=>null,
    'quote_endpoint'=>'/aivisiory/api/job-billing','required_actions'=>['validate_provider_cost','approve_margin_and_price','add_verified_fixed_price','create_linked_job'],
    'reason'=>'No verified fixed USD price is registered; no quote, paid dispatch or wallet debit is allowed.'];
  }
 }
}
