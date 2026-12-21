<?php
declare(strict_types=1);
namespace AIVisiory\AI;

/** Server-side selection before a quote. Never reroute an approved or failed job. */
final class GroqModelPolicy {
 public const FULL='openai/gpt-oss-120b';
 public const SMALL='openai/gpt-oss-20b';
 private const SIMPLE=['search_intent','keyword_recommendations','ctr_opportunities'];

 public static function allowed(string $service,mixed $model):bool {
  return $model===self::FULL || ($model===self::SMALL && in_array($service,self::SIMPLE,true));
 }

 public static function select(array $config,string $service):array {
  if(!array_key_exists('models',$config)){
   if(!self::allowed($service,$config['model']??null))throw new \InvalidArgumentException('INVALID_GROQ_PRICING');
   return $config;
  }
  $catalog=$config['models'];
  if(count($config)!==1 || !is_array($catalog) || array_diff(array_keys($catalog),[self::SMALL,self::FULL])){
   throw new \InvalidArgumentException('INVALID_GROQ_PRICING');
  }
  $model=self::allowed($service,self::SMALL)?self::SMALL:self::FULL;
  $entry=$catalog[$model]??null;
  if(!is_array($entry)||($entry['model']??null)!==$model)throw new \InvalidArgumentException('INVALID_GROQ_PRICING');
  return $entry;
 }

 public static function boundModel(array $snapshot):string {
  $model=$snapshot['template']['body']['model']??null;
  if(!self::allowed($snapshot['service'],$model)||($snapshot['provider_pricing']['model']??null)!==$model){
   throw new \RuntimeException('GROQ_MODEL_BINDING_MISMATCH');
  }
  return $model;
 }
}
