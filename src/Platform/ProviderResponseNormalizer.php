<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/ProviderProtocolContracts.php';
/** Offline parsing only. Caller must verify TLS, OAuth scope and HTTP response status. */
final class ProviderResponseNormalizer {
 public static function normalize(string $provider,int $httpStatus,string $json,bool $isReadOnly=true):array {
  ProviderProtocolContracts::responseContract($provider);
  $data=json_decode($json,true);
  if(!is_array($data) || json_last_error()!==JSON_ERROR_NONE)throw new \UnexpectedValueException('INVALID_PROVIDER_JSON');
  if($httpStatus<200 || $httpStatus>=300){
   $message=$data['error']['message']??$data['error_description']??$data['message']??'PROVIDER_HTTP_ERROR';
   return ['ok'=>false,'http_status'=>$httpStatus,'error'=>is_string($message)?substr($message,0,500):'PROVIDER_HTTP_ERROR','retryable'=>ProviderProtocolContracts::retryDecision($provider,$httpStatus,$isReadOnly,false)];
  }
  if(array_key_exists('error',$data))return ['ok'=>false,'http_status'=>$httpStatus,'error'=>'PROVIDER_ERROR_IN_SUCCESS_RESPONSE','retryable'=>false];
  // Associative decoding loses the distinction between an empty object and list.
  if(in_array($provider,['google_gsc','google_ga4','pagespeed','dataforseo'],true)){
   $shape=json_decode($json);
   if(!is_object($shape))throw new \UnexpectedValueException('INVALID_PROVIDER_OBJECT');
   if($provider==='pagespeed'&&property_exists($shape,'lighthouseResult')&&!is_object($shape->lighthouseResult))
    throw new \UnexpectedValueException('INVALID_LIGHTHOUSE_RESULT');
   if($provider==='dataforseo'&&(!is_array($shape->tasks??null)||!is_int($shape->status_code??null)
      ||($shape->status_code===20000&&!$shape->tasks)))throw new \UnexpectedValueException('INVALID_TASKS');
   if(in_array($provider,['google_gsc','google_ga4'],true)){
    if(property_exists($shape,'rows')){
     if(!is_array($shape->rows))throw new \UnexpectedValueException('INVALID_ROWS');
     foreach($shape->rows as $row)if(!is_object($row))throw new \UnexpectedValueException('INVALID_ROW');
    }
    if($provider==='google_ga4'&&property_exists($shape,'rowCount')
       &&(!is_int($shape->rowCount)||$shape->rowCount<count($shape->rows??[])))
     throw new \UnexpectedValueException('INVALID_ROW_COUNT');
   }
   unset($shape);
  }
  ProviderProtocolContracts::validateResponse($provider,$data);
  if($provider==='paypal'){
   $token=$data['access_token'];
   if(!is_string($token)||!preg_match('/^[A-Za-z0-9._~+\/-]+=*$/D',$token)
       ||(array_key_exists('token_type',$data)&&(!is_string($data['token_type'])||strcasecmp($data['token_type'],'Bearer')!==0))
       ||(array_key_exists('expires_in',$data)&&(!is_int($data['expires_in'])||$data['expires_in']<1)))
    throw new \UnexpectedValueException('INVALID_PAYPAL_TOKEN');
  }
  if(in_array($provider,['groq','anthropic'],true)){
   $field=$provider==='groq'?'choices':'content';
   $shape=json_decode($json);
   if(!is_array($shape->$field)||!$shape->$field||!is_object($shape->usage))
    throw new \UnexpectedValueException('INVALID_AI_RESPONSE');
   foreach($shape->$field as $entry)if(!is_object($entry))throw new \UnexpectedValueException('INVALID_AI_ENTRY');
  }
  if(in_array($provider,['google_gsc','google_ga4'],true)){
   $data['rows']=$data['rows']??[];
   return ['ok'=>true,'http_status'=>$httpStatus,'empty'=>$data['rows']===[],'data'=>$data];
  }
  if($provider==='dataforseo'){
   $taskErrors=[];
   foreach($data['tasks'] as $index=>$task){
    if(!is_array($task) || !is_int($task['status_code']??null))throw new \UnexpectedValueException('INVALID_TASK_STATUS');
    if($task['status_code']!==20000)$taskErrors[]=['index'=>$index,'status_code'=>$task['status_code'],'message'=>$task['status_message']??null];
   }
   $topOk=$data['status_code']===20000;
   return ['ok'=>$topOk && $taskErrors===[],'http_status'=>$httpStatus,'task_errors'=>$taskErrors,'data'=>$data];
  }
  return ['ok'=>true,'http_status'=>$httpStatus,'data'=>$data];
 }
}
