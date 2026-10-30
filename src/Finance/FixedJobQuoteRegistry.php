<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Fail-closed fixed-price registry: only explicitly verified server-side USD cents are eligible. */
final class FixedJobQuoteRegistry {
 public static function resolve(string $serviceId, string $configPath): array {
  if(!preg_match('/^[a-z][a-z0-9_]*$/D',$serviceId))throw new \DomainException('INVALID_SERVICE');
  if(!is_file($configPath)||!is_readable($configPath))throw new \DomainException('VERIFIED_PRICING_NOT_CONFIGURED');
  $raw=file_get_contents($configPath);
  if(!is_string($raw)||strlen($raw)>65536)throw new \DomainException('INVALID_PRICING_CONFIG');
  try{$config=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \DomainException('INVALID_PRICING_CONFIG',0,$e);}
  if(!is_array($config)||!is_array($config['services']??null))throw new \DomainException('INVALID_PRICING_CONFIG');
  $item=$config['services'][$serviceId]??null;
  if(!is_array($item)||($item['verified']??null)!==true||($item['billing_model']??null)!=='FIXED_PRICE'||($item['currency']??null)!=='USD'||!is_int($item['client_price_cents']??null)||$item['client_price_cents']<1||$item['client_price_cents']>100000000)throw new \DomainException('FIXED_PRICE_NOT_VERIFIED');
  return ['service_id'=>$serviceId,'currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>$item['client_price_cents']];
 }
}
