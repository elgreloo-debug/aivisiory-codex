<?php
declare(strict_types=1);
namespace AIVisiory\AI;
use AIVisiory\Integration\ExternalIntegrationPolicy;
require_once __DIR__.'/GroqIntegrationContract.php';
require_once __DIR__.'/../Integration/ExternalIntegrationPolicy.php';
/** Guarded HTTPS transport; live customer dispatch remains disabled by integration policy. */
final class GroqTransport {
 public static function request(array $template,string $apiKey, bool $financiallyAuthorized=false):array {
  GroqIntegrationContract::inspectRequest($template);
  if(!$financiallyAuthorized)throw new \LogicException('GROQ_FINANCIAL_AUTHORIZATION_REQUIRED');
  if(!preg_match('/^gsk_[A-Za-z0-9_-]{20,160}$/D',$apiKey))throw new \InvalidArgumentException('INVALID_API_KEY_FORMAT');
  ExternalIntegrationPolicy::assertApproved('groq_jobs');
  return self::send($template,$apiKey);
 }
 /** CLI-only, one fixed synthetic example per task. No caller-supplied payload, URL or wallet. */
 public static function operatorDemo(string $service):array {
  static $sent=[];
  if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'
   ||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__DIR__.'/../../scripts/groq_seo_geo_demo.php')
   ||($_SERVER['argv'][1]??null)!=='--authorized-pair'
   ||getenv('AIVISIORY_GROQ_DEMO_BUDGET_MICRO_USD')!=='10000'
   ||isset($sent[$service]))throw new \LogicException('DEMO_AUTHORIZATION_REQUIRED');
  $template=\GroqSeoGeoDemo::template($service);
  $sent[$service]=true;
  return self::send($template,GroqRuntimeSecret::load());
 }
 public static function assertAcceptanceContext(\PDO $db):void {
  if(getenv('GITHUB_ACTIONS')!=='true'||getenv('GITHUB_REPOSITORY')!=='elgreloo-debug/aivisiory-codex'||getenv('AIVISIORY_GROQ_ACCEPTANCE_REQUESTS')!=='AUTHORIZED'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||$db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')throw new \LogicException('GROQ_ACTIONS_ACCEPTANCE_REQUIRED');
 }
 public static function acceptanceRequest(\PDO $db,array $template,string $apiKey):array {
  self::assertAcceptanceContext($db);GroqIntegrationContract::inspectRequest($template);if(!preg_match('/^gsk_[A-Za-z0-9_-]{20,160}$/D',$apiKey))throw new \InvalidArgumentException('INVALID_API_KEY_FORMAT');return self::send($template,$apiKey);
 }
 /** Only fixed error categories may cross the transport boundary. */
 public static function rejection(int $http,string $body):string {
  $fallback=$http===400?'GROQ_BAD_REQUEST':'GROQ_FORBIDDEN';
  $response=json_decode(substr($body,0,4096),true,12);
  return match($response['error']['code']??null){
   'json_validate_failed'=>'GROQ_JSON_VALIDATION',
   'unsupported_parameter','unsupported_value'=>'GROQ_UNSUPPORTED_PARAMETER',
   'context_length_exceeded','max_tokens_exceeded'=>'GROQ_TOKEN_LIMIT',
   'model_permission_blocked','model_access_denied'=>'GROQ_MODEL_PERMISSION',
   'model_not_found','model_decommissioned'=>'GROQ_MODEL_OR_ROUTE_NOT_FOUND',
   'country_blocked','unsupported_country','region_restricted'=>'GROQ_REGION_RESTRICTED',
   default=>$fallback
  };
 }
 /** Preserve the approved internal cap and translate its field name only at the HTTP boundary. */
 public static function wireBody(array $template):array {
  GroqIntegrationContract::inspectRequest($template);
  $body=$template['body'];
  if(in_array($body['model'],['openai/gpt-oss-120b','openai/gpt-oss-20b'],true)){
   $body['max_completion_tokens']=$body['max_tokens'];
   unset($body['max_tokens']);
  }
  return $body;
 }
 private static function send(array $template,string $apiKey):array {
  if(!function_exists('curl_init'))throw new \RuntimeException('CURL_EXTENSION_REQUIRED');
  $json=json_encode(self::wireBody($template),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  if(strlen($json)>65536)throw new \InvalidArgumentException('REQUEST_TOO_LARGE');
  $ch=curl_init(GroqIntegrationContract::ENDPOINT);
  if($ch===false)throw new \RuntimeException('TRANSPORT_UNAVAILABLE');
  $body='';$overflow=false;
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$apiKey,'Content-Type: application/json','Accept: application/json'],CURLOPT_RETURNTRANSFER=>false,CURLOPT_HEADER=>false,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>25,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_MAXREDIRS=>0,CURLOPT_USERAGENT=>'AIVisiory-Groq-Executor/1.0',CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$body,&$overflow):int {if(strlen($body)+strlen($chunk)>262144){$overflow=true;return 0;}$body.=$chunk;return strlen($chunk);}]);
  try{$ok=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$errno=curl_errno($ch);}finally{curl_close($ch);}
  if($overflow)throw new \RuntimeException('GROQ_RESPONSE_TOO_LARGE');
  if($ok===false)throw new \RuntimeException(match($errno){6=>'GROQ_DNS_ERROR',28=>'GROQ_TIMEOUT',35,51,58,60=>'GROQ_TLS_ERROR',default=>'GROQ_NETWORK_ERROR'});
  if($http!==200)throw new \RuntimeException(match($http){400,403=>self::rejection($http,$body),401=>'GROQ_AUTH_ERROR',402=>'GROQ_PAYMENT_REQUIRED',404=>'GROQ_MODEL_OR_ROUTE_NOT_FOUND',429=>'GROQ_RATE_LIMITED',default=>$http>=500?'GROQ_UNAVAILABLE':'GROQ_HTTP_ERROR'});
  return ['http_status'=>200,'raw'=>$body];
 }
}
