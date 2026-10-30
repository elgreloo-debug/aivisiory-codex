<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/OfflineAIService.php';
require_once __DIR__.'/ProviderExecutionPlan.php';
require_once __DIR__.'/ProviderRequestBuilder.php';
require_once __DIR__.'/ProviderResponseNormalizer.php';
/** Pure, fail-closed orchestration for offline AI service development. Never performs I/O. */
final class OfflinePipeline {
 public static function build(string $serviceId,array $facts,array $context,array $pricing,int $budgetMicroUsd,int $reservedMicroUsd=0):array {
  $prepared=OfflineAIService::prepare($serviceId,$facts,$context);
  $preflight=ProviderExecutionPlan::build($prepared,$pricing,$budgetMicroUsd,$reservedMicroUsd);
  $request=ProviderRequestBuilder::build($prepared,$preflight);
  return ['status'=>'OFFLINE_ONLY','service_id'=>$serviceId,'prepared'=>$prepared,'preflight'=>$preflight,'request_template'=>$request,'network_called'=>false,'provider_called'=>false,'wallet_mutated'=>false,'billable'=>false,'requires_human_privacy_review'=>true];
 }
 /** Explicit fixture evaluation; never marks a simulated response as live or verified. */
 public static function evaluateFixture(array $pipeline,string $provider,string $fixtureEnvelope):array {
  if(($pipeline['status']??null)!=='OFFLINE_ONLY'||($pipeline['network_called']??null)!==false||($pipeline['provider_called']??null)!==false||($pipeline['wallet_mutated']??null)!==false||($pipeline['request_template']['send_allowed']??null)!==false||($pipeline['preflight']['can_execute']??null)!==false||($pipeline['request_template']['provider']??null)!==$provider||($pipeline['preflight']['provider']??null)!==$provider)throw new \InvalidArgumentException('Invalid offline pipeline');
  $result=ProviderResponseNormalizer::normalize($pipeline['prepared'],$provider,$fixtureEnvelope);
  return ['status'=>'OFFLINE_FIXTURE_VALIDATED','service_id'=>$pipeline['service_id'],'result'=>$result,'provider_called'=>false,'wallet_mutated'=>false,'billable'=>false,'evidence_verified'=>false,'human_review_required'=>true];
 }
}
