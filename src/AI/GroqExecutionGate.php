<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqIntegrationContract.php';
/** Fail-closed boundary between offline templates and a future metered provider call. */
final class GroqExecutionGate {
 public static function inspect(array $template,array $approval,array $reservation,array $pricing):array {
  $contract=GroqIntegrationContract::inspectRequest($template);
  $blockers=[];
  if(($approval['privacy_reviewed']??null)!==true || ($approval['explicit_execution_consent']??null)!==true)$blockers[]='PRIVACY_AND_CONSENT_REQUIRED';
  if(($approval['service_id']??null)!==($approval['approved_service_id']??null) || !is_string($approval['service_id']??null) || $approval['service_id']==='')$blockers[]='SERVICE_SCOPE_NOT_APPROVED';
  if(($pricing['status']??null)!=='VERIFIED'||!is_string($pricing['verified_at']??null)||$pricing['verified_at']==='')$blockers[]='PRICE_NOT_VERIFIED';
  $cap=$reservation['max_provider_cost_micro_usd']??null;
  if(!is_int($cap)||$cap<1||$cap>100000000)$blockers[]='INVALID_COST_CAP';
  if(($reservation['status']??null)!=='RESERVED'||!is_string($reservation['reservation_id']??null)||$reservation['reservation_id']==='')$blockers[]='WALLET_RESERVATION_REQUIRED';
  if(($reservation['service_id']??null)!==($approval['service_id']??null))$blockers[]='RESERVATION_SCOPE_MISMATCH';
  if(($reservation['model']??null)!==$contract['model'])$blockers[]='RESERVATION_MODEL_MISMATCH';
  $outputCap=$reservation['max_output_tokens']??null;
  if(!is_int($outputCap)||$outputCap<1||$outputCap>2048)$blockers[]='RESERVATION_TOKEN_LIMIT_REQUIRED';
  elseif($template['body']['max_tokens']>$outputCap)$blockers[]='RESERVATION_TOKEN_LIMIT_MISMATCH';
  // No external call is authorized here. Real dispatch requires verified DB-backed
  // reservation ownership, idempotency, atomic settlement and provider pricing.
  $blockers[]='LIVE_DISPATCH_NOT_IMPLEMENTED';
  return ['status'=>'BLOCKED','provider'=>'groq','model'=>$contract['model'],'blockers'=>array_values(array_unique($blockers)),'can_execute'=>false,'network_called'=>false,'wallet_charged'=>false];
 }
}
