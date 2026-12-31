<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/OfflineAIService.php';
/** Pure offline execution preflight. No provider credentials, network or wallet mutation. */
final class ProviderExecutionPlan {
 public static function build(array $prepared,array $pricing,int $maxSpendMicroUsd,int $reservedMicroUsd=0):array {
  if(($prepared['execution_mode']??'')!=='OFFLINE_PREPARATION'||!in_array($prepared['service_id']??'',OfflineAIService::SUPPORTED,true))throw new \InvalidArgumentException('Invalid AI preparation');
  if(($prepared['requires_human_privacy_review']??null)!==true)throw new \InvalidArgumentException('Privacy review required');
  if($maxSpendMicroUsd<0||$reservedMicroUsd<0||$reservedMicroUsd>$maxSpendMicroUsd)throw new \InvalidArgumentException('Invalid budget');
  $provider=$pricing['provider']??null;$model=$pricing['model']??null;
  if(!in_array($provider,['groq','claude','anthropic','openai'],true)||!is_string($model)||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._/-]{0,99}$~D',$model)||str_contains($model,'//')||str_contains($model,'..'))throw new \InvalidArgumentException('Invalid provider');
  foreach(['input_per_million_micro_usd','output_per_million_micro_usd','estimated_input_tokens','max_output_tokens'] as $key){if(!isset($pricing[$key])||!is_int($pricing[$key])||$pricing[$key]<0)throw new \InvalidArgumentException('Invalid price or token count');}
  $input=$pricing['estimated_input_tokens'];$output=$pricing['max_output_tokens'];
  if($input<1||$input>100000||$output<1||$output>16000)throw new \InvalidArgumentException('Token limits exceeded');
  $inputPrice=$pricing['input_per_million_micro_usd'];$outputPrice=$pricing['output_per_million_micro_usd'];
  if($inputPrice>1000000000||$outputPrice>1000000000)throw new \InvalidArgumentException('Price ceiling exceeded');
  $cost=(int)ceil($input*$inputPrice/1000000)+(int)ceil($output*$outputPrice/1000000);
  $priceStatus=$pricing['price_status']??null;
  $verified=$priceStatus==='VERIFIED' && ($pricing['verified_at']??null)!==null;
  $hasFacts=count($prepared['facts']??[])>0;
  $reasons=[];
  if(!$verified)$reasons[]='PROVIDER_PRICE_NOT_VERIFIED';
  if(!$hasFacts)$reasons[]='NO_EVIDENCE';
  if($cost>$maxSpendMicroUsd-$reservedMicroUsd)$reasons[]='BUDGET_EXCEEDED';
  $reasons[]='HUMAN_PRIVACY_REVIEW_REQUIRED';
  $reasons[]='LIVE_PROVIDER_AND_WALLET_NOT_CONNECTED';
  return ['status'=>'OFFLINE_PREFLIGHT_ONLY','service_id'=>$prepared['service_id'],'provider'=>$provider,'model'=>$model,'max_output_tokens'=>$output,'estimated_input_tokens'=>$input,'estimated_upper_cost_micro_usd'=>$cost,'budget_micro_usd'=>$maxSpendMicroUsd,'available_micro_usd'=>$maxSpendMicroUsd-$reservedMicroUsd,'price_status'=>$priceStatus,'can_execute'=>false,'provider_called'=>false,'wallet_reserved'=>false,'charged_micro_usd'=>0,'blockers'=>$reasons,'note'=>'Estimated ceiling is not a quote or charge. Server-side verified pricing, wallet reservation, privacy approval and live provider checks are required before execution.'];
 }
}
