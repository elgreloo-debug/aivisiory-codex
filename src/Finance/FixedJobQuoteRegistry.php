<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Fail-closed fixed-price registry: only explicitly verified server-side USD cents are eligible. */
require_once __DIR__.'/TargetMarginPolicy.php';
final class FixedJobQuoteRegistry {
 public static function commercial(string $id,string $path,int $providerCeiling=0):array {
  return self::read($id,$path,$providerCeiling);
 }
 public static function resolve(string $serviceId, string $configPath): array {
  return self::read($serviceId,$configPath,null);
 }
 private static function read(string $serviceId,string $configPath,?int $ceiling):array {
  if(!preg_match('/^[a-z][a-z0-9_]*$/D',$serviceId))throw new \DomainException('INVALID_SERVICE');
  return self::validate($serviceId,self::snapshot($configPath)[$serviceId]??null,$ceiling);
 }
 private static function snapshot(string $configPath):array {
  if(!is_file($configPath)||!is_readable($configPath))throw new \DomainException('VERIFIED_PRICING_NOT_CONFIGURED');
  $raw=file_get_contents($configPath,false,null,0,65537);
  if(!is_string($raw)||strlen($raw)>65536)throw new \DomainException('INVALID_PRICING_CONFIG');
  try{$config=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \DomainException('INVALID_PRICING_CONFIG',0,$e);}
  if(!is_array($config)||!is_array($config['services']??null))throw new \DomainException('INVALID_PRICING_CONFIG');
  return $config['services'];
 }
 public static function commercialBlocks(array $ids,string $path):array {
  try{$prices=self::snapshot($path);}
  catch(\DomainException $e){return array_fill_keys($ids,$e->getMessage());}
  $blocks=[];
  foreach($ids as $id){
   try{self::checkCommercialItem($id,$prices[$id]??null);}
   catch(\DomainException $e){$blocks[$id]=$e->getMessage();}
  }
  return $blocks;
 }
 public static function checkCommercialItem(string $id,mixed $item):void {
  if(!preg_match('/^[a-z][a-z0-9_]*$/D',$id))throw new \DomainException('INVALID_SERVICE');
  self::validate($id,$item,0);
 }
 public static function validCostReference(mixed $reference):bool {
  return is_string($reference)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D',$reference)
    &&!preg_match('/^(demo|example|test|mock|fixture|unknown|tbd)/i',$reference);
 }
 private static function validate(string $serviceId,mixed $item,?int $ceiling):array {
  if(!is_array($item)||($item['verified']??null)!==true||($item['billing_model']??null)!=='FIXED_PRICE'||($item['currency']??null)!=='USD'||!is_int($item['client_price_cents']??null)||$item['client_price_cents']<1||$item['client_price_cents']>100000000)throw new \DomainException('FIXED_PRICE_NOT_VERIFIED');
  if($ceiling!==null){
   if(!self::validCostReference($item['cost_reference']??null))throw new \DomainException('COST_REFERENCE_REQUIRED');
   $cost=$item['max_variable_cost_micro_usd']??null;
   $expiry=$item['valid_until_utc']??null;
   if(!is_int($cost)||$cost<=0||$cost>900000000000000||$ceiling<0||$cost<$ceiling)throw new \DomainException('COST_NOT_VERIFIED');
   if(!is_string($expiry)||!preg_match('/^(20[0-9]{2})-([0-9]{2})-([0-9]{2})$/D',$expiry,$date)
      ||!checkdate((int)$date[2],(int)$date[3],(int)$date[1])||$expiry<gmdate('Y-m-d'))throw new \DomainException('STALE_PRICE');
   $processing=array_key_exists('payment_cost_bps',$item)?$item['payment_cost_bps']:0;
   if($item['client_price_cents']<TargetMarginPolicy::serviceFloor($cost,$processing))throw new \DomainException('MARGIN_BELOW_TARGET');
  }
  return ['service_id'=>$serviceId,'currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>$item['client_price_cents']];
 }
}
