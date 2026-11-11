<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqIntegrationContract.php';
/** Integer-only provider-cost estimates. Caller must load pricing from trusted server storage.
 * Format/freshness checks are not independent tariff verification or customer settlement. */
final class GroqUsageCost {
 public const VERSION='groq-cost-micro-usd-20261111';
 private static function integer(mixed $n,int $min,int $max):int {
  if(PHP_INT_SIZE<8||!is_int($n)||$n<$min||$n>$max)throw new \InvalidArgumentException('INVALID_GROQ_COST_INTEGER');return $n;
 }
 public static function pricing(array $price,string $model,?\DateTimeImmutable $now=null):array {
  GroqIntegrationContract::model($model);
  if(($price['status']??null)!=='VERIFIED'||($price['provider']??null)!=='groq'||($price['model']??null)!==$model||($price['currency']??null)!=='USD')throw new \InvalidArgumentException('PRICE_NOT_VERIFIED');
  $stamp=$price['verified_at']??null;
  if(!is_string($stamp)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$stamp))throw new \InvalidArgumentException('PRICE_NOT_VERIFIED');
  $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$stamp,new \DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d\TH:i:s\Z')!==$stamp||(int)$date->format('Y')<1)throw new \InvalidArgumentException('PRICE_NOT_VERIFIED');
  $age=($now??new \DateTimeImmutable('now'))->getTimestamp()-$date->getTimestamp();
  if($age<0||$age>86400)throw new \InvalidArgumentException('PRICE_NOT_VERIFIED');
  $source=$price['source_url']??null;
  if(!in_array($source,['https://groq.com/pricing','https://groq.com/pricing/','https://console.groq.com/docs/models','https://console.groq.com/docs/model/'.$model],true))throw new \InvalidArgumentException('PRICE_NOT_VERIFIED');
  foreach(['input_per_million_micro_usd','output_per_million_micro_usd'] as $key)self::integer($price[$key]??null,1,1000000000);
  return array_intersect_key($price,array_flip(['provider','model','currency','status','verified_at','source_url','input_per_million_micro_usd','output_per_million_micro_usd']));
 }
 private static function amount(int $tokens,int $rate):int {return intdiv($tokens*$rate+999999,1000000);}
 public static function ceiling(array $price,string $model,int $inputCap,int $outputCap,?\DateTimeImmutable $now=null):array {
  $p=self::pricing($price,$model,$now);self::integer($inputCap,1,1000000);self::integer($outputCap,1,2048);
  $cost=self::amount($inputCap,$p['input_per_million_micro_usd'])+self::amount($outputCap,$p['output_per_million_micro_usd']);
  return ['version'=>self::VERSION,'model'=>$model,'currency'=>'USD','input_token_cap'=>$inputCap,'output_token_cap'=>$outputCap,'ceiling_micro_usd'=>$cost,'pricing_snapshot'=>$p,'provider_invoice_verified'=>false,'customer_charge_allowed'=>false];
 }
 public static function reviewUsage(array $price,string $model,array $usage,int $inputCap,int $outputCap,?\DateTimeImmutable $now=null):array {
  $quote=self::ceiling($price,$model,$inputCap,$outputCap,$now);
  if(count($usage)!==3||array_diff(array_keys($usage),['prompt_tokens','completion_tokens','total_tokens']))throw new \InvalidArgumentException('INVALID_USAGE');
  foreach(['prompt_tokens','completion_tokens','total_tokens'] as $key)self::integer($usage[$key]??null,0,2000000);
  if($usage['prompt_tokens']+$usage['completion_tokens']!==$usage['total_tokens'])throw new \InvalidArgumentException('INCONSISTENT_USAGE');
  $within=$usage['prompt_tokens']<=$inputCap&&$usage['completion_tokens']<=$outputCap;
  $cost=self::amount($usage['prompt_tokens'],$quote['pricing_snapshot']['input_per_million_micro_usd'])+self::amount($usage['completion_tokens'],$quote['pricing_snapshot']['output_per_million_micro_usd']);
  return $quote+['status'=>$within?'REPORTED_USAGE_WITHIN_CAP':'REVIEW_REQUIRED','reported_usage'=>$usage,'calculated_micro_usd'=>$cost,'usage_within_cap'=>$within,'reason'=>$within?null:'PROVIDER_TOKEN_CAP_EXCEEDED'];
 }
 public static function requestDigest(array $template):string {
  GroqIntegrationContract::inspectRequest($template);
  return hash('sha256',json_encode(['endpoint'=>$template['endpoint'],'method'=>$template['method'],'body'=>$template['body']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
}
