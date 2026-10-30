<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqIntegrationContract.php';
require_once __DIR__.'/ProviderResponseNormalizer.php';
/** Offline-only verification of Groq chat completion envelopes; never accepts credentials. */
final class GroqFixtureReview {
 public static function review(array $prepared,string $expectedModel,string $raw):array {
  $expectedModel=GroqIntegrationContract::model($expectedModel);
  if(strlen($raw)>262144)throw new \InvalidArgumentException('ENVELOPE_TOO_LARGE');
  try{$response=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \InvalidArgumentException('INVALID_GROQ_JSON',0,$e);}
  if(!is_array($response)||array_is_list($response))throw new \InvalidArgumentException('INVALID_GROQ_ENVELOPE');
  if(isset($response['error']))throw new \InvalidArgumentException('GROQ_ERROR_RESPONSE');
  if(($response['object']??null)!=='chat.completion')throw new \InvalidArgumentException('NOT_CHAT_COMPLETION');
  if(($response['model']??null)!==$expectedModel)throw new \InvalidArgumentException('MODEL_MISMATCH');
  if(!isset($response['choices'])||!is_array($response['choices'])||count($response['choices'])!==1||($response['choices'][0]['index']??null)!==0)throw new \InvalidArgumentException('INVALID_CHOICES');
  $choice=$response['choices'][0];
  if(($choice['message']['role']??null)!=='assistant'||($choice['finish_reason']??null)!=='stop')throw new \InvalidArgumentException('INCOMPLETE_RESPONSE');
  $usage=$response['usage']??null;
  if(!is_array($usage))throw new \InvalidArgumentException('MISSING_USAGE');
  foreach(['prompt_tokens','completion_tokens','total_tokens'] as $key){if(!is_int($usage[$key]??null)||$usage[$key]<0||$usage[$key]>1000000)throw new \InvalidArgumentException('INVALID_USAGE');}
  if($usage['prompt_tokens']+$usage['completion_tokens']!==$usage['total_tokens'])throw new \InvalidArgumentException('INCONSISTENT_USAGE');
  $normalized=ProviderResponseNormalizer::normalize($prepared,'groq',$raw);
  return ['status'=>'OFFLINE_FIXTURE_VALID','model'=>$expectedModel,'usage'=>array_intersect_key($usage,array_flip(['prompt_tokens','completion_tokens','total_tokens'])),'normalized'=>$normalized,'live_tested'=>false,'provider_called'=>false,'pricing_verified'=>false,'charge_allowed'=>false];
 }
}
