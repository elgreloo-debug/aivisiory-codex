<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/OfflineAIService.php';
require_once __DIR__.'/ProviderExecutionPlan.php';
require_once __DIR__.'/ProviderRequestBuilder.php';
require_once __DIR__.'/GroqIntegrationContract.php';
require_once __DIR__.'/GroqFixtureReview.php';
/** End-to-end offline contract for each supported Groq-backed analysis. Never makes a network call. */
final class GroqServiceIntegration {
 public static function prepare(string $serviceId,array $facts,array $context,array $pricing,int $budgetMicroUsd):array {
  if(($pricing['provider']??null)!=='groq')throw new \InvalidArgumentException('GROQ_PROVIDER_REQUIRED');
  $prepared=OfflineAIService::prepare($serviceId,$facts,$context);
  $preflight=ProviderExecutionPlan::build($prepared,$pricing,$budgetMicroUsd);
  $template=ProviderRequestBuilder::build($prepared,$preflight);
  $contract=GroqIntegrationContract::inspectRequest($template);
  if($contract['model']!==$pricing['model'])throw new \LogicException('MODEL_BINDING_FAILED');
  return ['service_id'=>$serviceId,'prepared'=>$prepared,'preflight'=>$preflight,'template'=>$template,'contract'=>$contract,'status'=>'OFFLINE_ONLY','live_enabled'=>false];
 }
 public static function verifyFixture(array $integration,string $raw):array {
  if(($integration['status']??null)!=='OFFLINE_ONLY'||($integration['live_enabled']??null)!==false)throw new \InvalidArgumentException('UNTRUSTED_INTEGRATION');
  $prepared=$integration['prepared']??null;$template=$integration['template']??null;
  if(!is_array($prepared)||!is_array($template)||($prepared['service_id']??null)!==($integration['service_id']??null))throw new \InvalidArgumentException('SERVICE_BINDING_FAILED');
  $contract=GroqIntegrationContract::inspectRequest($template);
  if(($integration['contract']['model']??null)!==$contract['model'])throw new \InvalidArgumentException('MODEL_BINDING_FAILED');
  $review=GroqFixtureReview::review($prepared,$contract['model'],$raw);
  return ['service_id'=>$integration['service_id'],'status'=>'OFFLINE_FIXTURE_VALID','review'=>$review,'live_enabled'=>false,'provider_called'=>false,'customer_charge_allowed'=>false];
 }
}
