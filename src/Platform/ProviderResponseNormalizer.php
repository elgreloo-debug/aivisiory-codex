<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/ProviderProtocolContracts.php';
/** Offline parsing only. Caller must verify TLS, OAuth scope and HTTP response status. */
final class ProviderResponseNormalizer {
 public static function normalize(string $provider,int $httpStatus,string $json,bool $isReadOnly=true):array {
  ProviderProtocolContracts::get($provider);
  $data=json_decode($json,true);
  if(!is_array($data) || json_last_error()!==JSON_ERROR_NONE)throw new \UnexpectedValueException('INVALID_PROVIDER_JSON');
  if($httpStatus<200 || $httpStatus>=300){
   $message=$data['error']['message']??$data['error_description']??$data['message']??'PROVIDER_HTTP_ERROR';
   return ['ok'=>false,'http_status'=>$httpStatus,'error'=>is_string($message)?substr($message,0,500):'PROVIDER_HTTP_ERROR','retryable'=>ProviderProtocolContracts::retryDecision($provider,$httpStatus,$isReadOnly,false)];
  }
  if(isset($data['error']))return ['ok'=>false,'http_status'=>$httpStatus,'error'=>'PROVIDER_ERROR_IN_SUCCESS_RESPONSE','retryable'=>false];
  ProviderProtocolContracts::validateResponse($provider,$data);
  if(in_array($provider,['google_gsc','google_ga4'],true)){
   if(isset($data['rows']) && !is_array($data['rows']))throw new \UnexpectedValueException('INVALID_ROWS');
   $data['rows']=$data['rows']??[];
   return ['ok'=>true,'http_status'=>$httpStatus,'empty'=>$data['rows']===[],'data'=>$data];
  }
  if($provider==='dataforseo'){
   if(!is_array($data['tasks']))throw new \UnexpectedValueException('INVALID_TASKS');
   $taskErrors=[];
   foreach($data['tasks'] as $index=>$task){
    if(!is_array($task) || !isset($task['status_code']))throw new \UnexpectedValueException('INVALID_TASK_STATUS');
    if((int)$task['status_code']!==20000)$taskErrors[]=['index'=>$index,'status_code'=>$task['status_code'],'message'=>$task['status_message']??null];
   }
   $topOk=(int)$data['status_code']===20000;
   return ['ok'=>$topOk && $taskErrors===[],'http_status'=>$httpStatus,'task_errors'=>$taskErrors,'data'=>$data];
  }
  return ['ok'=>true,'http_status'=>$httpStatus,'data'=>$data];
 }
}
