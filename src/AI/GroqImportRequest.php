<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqWorkbenchAdapter.php';
/** Authenticated local-report route helper; caller must enforce identity and CSRF. No network. */
final class GroqImportRequest {
 public static function handle(\PDO $db,int $tenant,int $user,int $project,array $request):array {
  \AIVisiory\LocalAnalysis\LocalReportStore::project($db,$tenant,$user,$project);
  if(in_array($request['groq_action']??null,['job_quote','job_confirm','job_status','job_cancel'],true)){require_once __DIR__.'/GroqJobRequest.php';return GroqJobRequest::handle($db,$tenant,$user,$project,$request);}
  $allowed=['csrf','project_id','report_kind','groq_action','service','facts','observed_at','response','input_digest','request_key','lang'];
  if(array_diff(array_keys($request),$allowed))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT');
  $action=$request['groq_action']??null;$service=$request['service']??null;$facts=$request['facts']??null;$lang=$request['lang']??'en';
  if(!in_array($action,['prepare','import'],true)||!is_string($service)||!is_array($facts)||!is_string($lang))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT');
  $digest=GroqWorkbenchAdapter::inputDigest($service,$facts,$lang);
  if($action==='prepare'){
   if(array_intersect(array_keys($request),['observed_at','response','input_digest','request_key']))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT');
   return ['input_digest'=>$digest,'provider_called'=>false,'billing_status'=>'NOT_BILLABLE','charged_cents'=>0];
  }
  foreach(['observed_at','response','input_digest','request_key'] as $key)if(!is_string($request[$key]??null))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT');
  if(strlen($request['response'])>262144)throw new \InvalidArgumentException('INVALID_GROQ_IMPORT');
  $saved=GroqWorkbenchAdapter::saveImported($db,$tenant,$user,$project,$service,$facts,$request['observed_at'],$request['response'],$request['input_digest'],$request['request_key'],$lang);
  return $saved+['saved'=>\AIVisiory\ServiceWorkbench\Store::get($db,$tenant,$user,$project,$saved['report_id']),'provider_called'=>false,'billing_status'=>'NOT_BILLABLE','charged_cents'=>0];
 }
}
