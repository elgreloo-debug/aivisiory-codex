<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/AIResultValidator.php';
require_once __DIR__.'/OfflineAIService.php';
/** Offline normalization of saved/mock provider responses; does not contact providers. */
final class ProviderResponseNormalizer {
 public static function normalize(array $prepared,string $provider,string $raw):array {
  if(!in_array($provider,['groq','claude','anthropic','openai'],true))throw new \InvalidArgumentException('Unsupported provider');
  if(strlen($raw)>262144)throw new \InvalidArgumentException('Provider envelope too large');
  try{$envelope=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \InvalidArgumentException('Invalid provider envelope',0,$e);}
  if(!is_array($envelope)||array_is_list($envelope))throw new \InvalidArgumentException('Invalid provider envelope');
  if(isset($envelope['error'])||($envelope['status']??null)==='error')throw new \InvalidArgumentException('Provider error response');
  if($provider==='groq'||$provider==='openai'){
   if($provider==='openai'&&(!is_array($envelope['choices']??null)||count($envelope['choices'])!==1
      ||isset($envelope['choices'][0]['message']['refusal'])||isset($envelope['choices'][0]['message']['tool_calls'])
      ||($envelope['choices'][0]['message']['role']??null)!=='assistant')){
    throw new \InvalidArgumentException('Expected one assistant answer');
   }
   $choice=$envelope['choices'][0]??null;
   if(!is_array($choice)||($choice['finish_reason']??null)!=='stop'||!is_string($choice['message']['content']??null))throw new \InvalidArgumentException('Incomplete chat response');
   $content=$choice['message']['content'];
   $usage=self::usage($envelope['usage']??null,['prompt_tokens','completion_tokens','total_tokens']);
   if($provider==='openai'&&$usage['prompt_tokens']+$usage['completion_tokens']!==$usage['total_tokens'])
    throw new \InvalidArgumentException('Inconsistent token usage');
  }else{
   if(($envelope['stop_reason']??null)!=='end_turn'||!is_array($envelope['content']??null)||count($envelope['content'])!==1||($envelope['content'][0]['type']??null)!=='text'||!is_string($envelope['content'][0]['text']??null))throw new \InvalidArgumentException('Incomplete Claude response');
   $content=$envelope['content'][0]['text'];
   $usage=self::usage($envelope['usage']??null,['input_tokens','output_tokens']);
  }
  if(strlen($content)>131072)throw new \InvalidArgumentException('Response content too large');
  try{$data=json_decode($content,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \InvalidArgumentException('Invalid model JSON',0,$e);}
  if(!is_array($data)||array_is_list($data)||array_keys($data)!==['findings']||!is_array($data['findings'])||!array_is_list($data['findings']))throw new \InvalidArgumentException('Expected findings object');
  $result=AIResultValidator::validate($prepared,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
  $result['response_format']='PROVIDER_ENVELOPE_NORMALIZED';
  $result['provider_label']=$provider;
  $result['model']=is_string($envelope['model']??null)?substr($envelope['model'],0,120):null;
  $result['usage']=$usage;
  $result['provider_called']=false;
  $result['source']='OFFLINE_FIXTURE_UNVERIFIED';
  return $result;
 }
 private static function usage(mixed $usage,array $fields):array {
  if(!is_array($usage))throw new \InvalidArgumentException('Missing provider usage');
  $out=[];
  foreach($fields as $field){
   $value=$usage[$field]??null;
   if(!is_int($value)||$value<0)throw new \InvalidArgumentException('Invalid provider usage');
   $out[$field]=$value;
  }
  return $out;
 }
}
