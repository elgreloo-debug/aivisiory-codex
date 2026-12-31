<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
use AIVisiory\Integration\ExternalIntegrationPolicy;
require_once __DIR__.'/../Integration/ExternalIntegrationPolicy.php';

/** Explicit, read-only, bounded credential probe for supported AI providers. */
final class ProviderLiveProbe {
 public static function plan(string $provider, array $profile):array {
  $clean=ProviderProfiles::validate($provider,$profile);
  if(!ProviderProfiles::completeness($provider,$clean)['configured'])throw new \InvalidArgumentException('MISSING_CREDENTIALS');
  return match($provider){
   'groq'=>['url'=>'https://api.groq.com/openai/v1/models','headers'=>['Authorization: Bearer '.$clean['api_key']]],
   'anthropic'=>['url'=>'https://api.anthropic.com/v1/models?limit=1','headers'=>['x-api-key: '.$clean['api_key'],'anthropic-version: 2023-06-01']],
   default=>throw new \InvalidArgumentException('LIVE_PROBE_NOT_SUPPORTED')
  };
 }
 public static function run(string $provider,array $profile):array {
  ExternalIntegrationPolicy::assertApproved($provider);
  $plan=self::plan($provider,$profile);
  if(!function_exists('curl_init'))return ['status'=>'error','code'=>'CURL_UNAVAILABLE','message'=>'PHP cURL не установлен; проверка API невозможна.','connection_tested'=>false];
  $handle=curl_init($plan['url']);
  if($handle===false)return ['status'=>'error','code'=>'CURL_UNAVAILABLE','message'=>'Не удалось запустить проверку API.','connection_tested'=>false];
  $body='';
  curl_setopt_array($handle,[CURLOPT_HTTPHEADER=>$plan['headers'],CURLOPT_RETURNTRANSFER=>false,CURLOPT_HEADER=>false,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>(PHP_SAPI==='cli'?10:3),CURLOPT_TIMEOUT=>(PHP_SAPI==='cli'?30:7),CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_MAXREDIRS=>0,CURLOPT_USERAGENT=>'AIVisiory-Provider-Diagnostics/1.0',CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$body):int {if(strlen($body)+strlen($chunk)>65536)return 0;$body.=$chunk;return strlen($chunk);}]);
  try {
   $ok=curl_exec($handle);$http=(int)curl_getinfo($handle,CURLINFO_HTTP_CODE);$errno=curl_errno($handle);
  }finally{curl_close($handle);}
  if($ok===false){$kind=match($errno){6=>'dns',28=>'timeout',35,51,58,60=>'tls',default=>'connection'};return ProviderConnectionResult::fromHttp($provider,0,$kind);}
  $result=ProviderConnectionResult::fromHttp($provider,$http);
  if($http!==200)return $result;
  $decoded=json_decode($body,true);
  // Both provider model-list endpoints return a top-level array named data.
  if(!is_array($decoded)||!is_array($decoded['data']??null)||!array_is_list($decoded['data'])
    ||!is_string($decoded['data'][0]['id']??null)||trim($decoded['data'][0]['id'])==='')return ['status'=>'error','code'=>'UNEXPECTED_RESPONSE','message'=>'API ответил, но структура ответа не соответствует ожидаемой.','connection_tested'=>true];
  return ['status'=>'connected','code'=>'AUTHENTICATED','message'=>'Авторизация API подтверждена ответом списка моделей. Генерация текста и платные операции не проверялись.','connection_tested'=>true,'authenticated'=>true];
 }
}
