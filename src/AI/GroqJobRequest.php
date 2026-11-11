<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqJobRuntime.php';
/** Existing endpoint supplies authenticated scope and validates CSRF before this helper. */
final class GroqJobRequest {
 public static function handle(\PDO $db,int $tenant,int $user,int $project,array $r):array {
  $action=$r['groq_action']??null;$common=['csrf','project_id','report_kind','groq_action','lang'];$extra=match($action){'job_quote'=>['service','facts','request_key'],'job_confirm'=>['job_id','confirmation_token'],'job_status','job_cancel'=>['job_id'],default=>throw new \InvalidArgumentException('INVALID_GROQ_JOB_ACTION')};
  if(array_diff(array_keys($r),array_merge($common,$extra)))throw new \InvalidArgumentException('INVALID_GROQ_JOB_REQUEST');$jobs=GroqJobRuntime::service($db);
  if($action==='job_quote'){if(!is_string($r['service']??null)||!is_array($r['facts']??null)||!is_string($r['request_key']??null)||!is_string($r['lang']??'en'))throw new \InvalidArgumentException('INVALID_GROQ_JOB_REQUEST');return $jobs->quote($tenant,$user,$project,$r['service'],$r['facts'],$r['request_key'],$r['lang']??'en');}
  if(!is_string($r['job_id']??null))throw new \InvalidArgumentException('INVALID_GROQ_JOB_REQUEST');
  return match($action){'job_status'=>$jobs->status($tenant,$user,$project,$r['job_id']),'job_cancel'=>$jobs->cancel($tenant,$user,$project,$r['job_id']),default=>is_string($r['confirmation_token']??null)?$jobs->confirm($tenant,$user,$project,$r['job_id'],$r['confirmation_token']):throw new \InvalidArgumentException('INVALID_GROQ_JOB_REQUEST')};
 }
}
