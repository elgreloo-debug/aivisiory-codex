<?php
declare(strict_types=1);
namespace AIVisiory\AI;
/** Strict offline contract for a future explicitly authorized, metered Groq adapter. */
final class GroqIntegrationContract {
 public const ENDPOINT='https://api.groq.com/openai/v1/chat/completions';
 public static function model(string $model):string {
  if(strlen($model)>100 || !preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._/-]*$~D',$model) || str_contains($model,'//') || str_contains($model,'..'))throw new \InvalidArgumentException('INVALID_GROQ_MODEL');
  return $model;
 }
 public static function inspectRequest(array $request):array {
  if(($request['endpoint']??null)!==self::ENDPOINT || ($request['method']??null)!=='POST' || ($request['provider']??null)!=='groq' || ($request['send_allowed']??null)!==false || ($request['credentials_included']??null)!==false)throw new \InvalidArgumentException('UNSAFE_REQUEST_TEMPLATE');
  $body=$request['body']??null;
  if(!is_array($body))throw new \InvalidArgumentException('INVALID_BODY');
  if(!is_string($body['model']??null))throw new \InvalidArgumentException('INVALID_GROQ_MODEL');
  self::model($body['model']);
  if(($body['response_format']['type']??null)!=='json_object')throw new \InvalidArgumentException('JSON_MODE_REQUIRED');
  if(!is_array($body['messages']??null)||count($body['messages'])!==2||($body['messages'][0]['role']??null)!=='system'||($body['messages'][1]['role']??null)!=='user')throw new \InvalidArgumentException('INVALID_MESSAGES');
  if(!is_int($body['max_tokens']??null) || $body['max_tokens']>2048 || $body['max_tokens']<1)throw new \InvalidArgumentException('TOKEN_LIMIT_REQUIRED');
  foreach($body['messages'] as $message){if(!is_string($message['content']??null)||trim($message['content'])===''||strlen($message['content'])>32768)throw new \InvalidArgumentException('INVALID_MESSAGE_CONTENT');}
  if(isset($body['stream']) && $body['stream']!==false)throw new \InvalidArgumentException('STREAMING_NOT_ALLOWED');
  return ['provider'=>'groq','model'=>$body['model'],'endpoint'=>self::ENDPOINT,'mode'=>'OFFLINE_CONTRACT_ONLY','live_tested'=>false,'paid_call_allowed'=>false];
 }
}
