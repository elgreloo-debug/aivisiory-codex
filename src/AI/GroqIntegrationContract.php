<?php
declare(strict_types=1);
namespace AIVisiory\AI;
/** Strict offline contract for a future explicitly authorized, metered Groq adapter. */
final class GroqIntegrationContract {
 public const VERSION='groq-request-guard-20261111';
 public const ENDPOINT='https://api.groq.com/openai/v1/chat/completions';
 public static function model(string $model):string {
  if(strlen($model)>100 || !preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._/-]*$~D',$model) || str_contains($model,'//') || str_contains($model,'..'))throw new \InvalidArgumentException('INVALID_GROQ_MODEL');
  return $model;
 }
 public static function inspectRequest(array $request):array {
  if(($request['endpoint']??null)!==self::ENDPOINT || ($request['method']??null)!=='POST' || ($request['provider']??null)!=='groq' || ($request['send_allowed']??null)!==false || ($request['credentials_included']??null)!==false)throw new \InvalidArgumentException('UNSAFE_REQUEST_TEMPLATE');
  $body=$request['body']??null;
  if(!is_array($body)||array_is_list($body)||array_diff(array_keys($body),['model','temperature','max_tokens','messages','response_format','stream','reasoning_effort']))throw new \InvalidArgumentException('INVALID_BODY');
  if(!is_string($body['model']??null))throw new \InvalidArgumentException('INVALID_GROQ_MODEL');
  self::model($body['model']);
  if(array_key_exists('temperature',$body)&&((!is_int($body['temperature'])&&!is_float($body['temperature']))||!is_finite((float)$body['temperature'])||$body['temperature']<0||$body['temperature']>2))throw new \InvalidArgumentException('INVALID_TEMPERATURE');
  if(array_key_exists('reasoning_effort',$body)&&!in_array($body['reasoning_effort'],['low','medium','high'],true))throw new \InvalidArgumentException('INVALID_REASONING_EFFORT');
  if(!is_array($body['response_format']??null)||array_keys($body['response_format'])!==['type']||($body['response_format']['type']??null)!=='json_object')throw new \InvalidArgumentException('JSON_MODE_REQUIRED');
  if(!is_array($body['messages']??null)||!array_is_list($body['messages'])||count($body['messages'])!==2||($body['messages'][0]['role']??null)!=='system'||($body['messages'][1]['role']??null)!=='user')throw new \InvalidArgumentException('INVALID_MESSAGES');
  if(!is_int($body['max_tokens']??null) || $body['max_tokens']>2048 || $body['max_tokens']<1)throw new \InvalidArgumentException('TOKEN_LIMIT_REQUIRED');
  foreach($body['messages'] as $message){if(!is_array($message)||count($message)!==2||array_diff(array_keys($message),['role','content']))throw new \InvalidArgumentException('INVALID_MESSAGES');if(!is_string($message['content']??null)||trim($message['content'])===''||strlen($message['content'])>32768||!preg_match('//u',$message['content'])||str_contains($message['content'],"\0"))throw new \InvalidArgumentException('INVALID_MESSAGE_CONTENT');}
  if(array_key_exists('stream',$body) && $body['stream']!==false)throw new \InvalidArgumentException('STREAMING_NOT_ALLOWED');
  return ['contract_version'=>self::VERSION,'provider'=>'groq','model'=>$body['model'],'endpoint'=>self::ENDPOINT,'mode'=>'OFFLINE_CONTRACT_ONLY','live_tested'=>false,'paid_call_allowed'=>false];
 }
}
