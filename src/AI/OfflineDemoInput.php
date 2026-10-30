<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/OfflinePipeline.php';
/** Boundary for user-entered offline demo: never permits forged external provenance. */
final class OfflineDemoInput {
 public static function build(array $input):array {
  $service=$input['service_id']??'';
  if(!is_string($service)||!in_array($service,OfflineAIService::SUPPORTED,true))throw new \InvalidArgumentException('Invalid service');
  $text=$input['observation']??'';
  if(!is_string($text)||trim($text)===''||strlen($text)>1500)throw new \InvalidArgumentException('Observation must be 1–1500 bytes');
  $objective=$input['objective']??'';
  if(!is_string($objective)||trim($objective)===''||strlen($objective)>250)throw new \InvalidArgumentException('Invalid objective');
  $lang=$input['language']??'en';
  if(!in_array($lang,['en','ru','uk'],true))throw new \InvalidArgumentException('Invalid language');
  // Internal-only demo adapter; never selected or supplied by customers.
  if(array_key_exists('provider',$input))throw new \InvalidArgumentException('Provider selection is not a customer input');
  $provider='groq';
  // Pricing is deliberately unverified, noncommercial and never taken from the client.
  $pricing=['provider'=>$provider,'model'=>'offline-demo','input_per_million_micro_usd'=>0,'output_per_million_micro_usd'=>0,'estimated_input_tokens'=>500,'max_output_tokens'=>500,'price_status'=>'DEMO','verified_at'=>null];
  $facts=[['source'=>'USER_INPUT','observed_at'=>gmdate('Y-m-d\TH:i:s\Z'),'field'=>'user_observation','value'=>trim($text)]];
  $pipeline=OfflinePipeline::build($service,$facts,['language'=>$lang,'objective'=>trim($objective)],$pricing,0);
  return ['status'=>'OFFLINE_DEMO','service_id'=>$service,'prepared'=>$pipeline['prepared'],'preflight'=>['status'=>$pipeline['preflight']['status'],'can_execute'=>false,'blockers'=>$pipeline['preflight']['blockers']],'send_allowed'=>false,'provider_called'=>false,'wallet_mutated'=>false,'billable'=>false,'notice'=>'User-entered observation only; no external metrics verified, no AI recommendations generated.'];
 }
}
