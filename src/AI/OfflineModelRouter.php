<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/ProviderExecutionPlan.php';
/** Server-owned, deterministic offline model routing. Never calls providers or changes balances. */
final class OfflineModelRouter {
 public static function choose(array $prepared,array $catalog,int $budgetMicroUsd,int $reservedMicroUsd=0,string $complexity='simple',?\DateTimeImmutable $now=null,?string $requestedModelId=null):array {
  $now=($now??new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
  if(!in_array($complexity,['simple','complex'],true))throw new \InvalidArgumentException('Invalid complexity');
  if($budgetMicroUsd<0||$reservedMicroUsd<0||$reservedMicroUsd>$budgetMicroUsd)throw new \InvalidArgumentException('Invalid budget');
  if(count($catalog)>30)throw new \InvalidArgumentException('Catalog too large');
  $candidates=[];$rejected=[];
  foreach($catalog as $i=>$entry){
   if(!is_array($entry))throw new \InvalidArgumentException('Invalid catalog row');
   $id=(string)$i;
   // An explicit server-side choice must still satisfy every approval and budget guard.
   if($requestedModelId!==null&&$requestedModelId!==$id){$rejected[$id]='NOT_REQUESTED';continue;}
   if($requestedModelId===null&&in_array($entry['provider']??null,['claude','anthropic'],true)){
    $rejected[$id]='EXPLICIT_SELECTION_REQUIRED';continue;
   }
   try {
    if(($entry['enabled']??null)!==true||($entry['admin_approved']??null)!==true||($entry['privacy_approved']??null)!==true) { $rejected[$id]='NOT_APPROVED';continue; }
    if(($entry['price_status']??null)!=='VERIFIED'||!is_string($entry['verified_at']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',$entry['verified_at'])){$rejected[$id]='PRICE_NOT_VERIFIED';continue;}
    $stamp=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',str_replace('Z','+00:00',$entry['verified_at']));
    if(!$stamp || $stamp->format('Y-m-d\TH:i:sP')!==str_replace('Z','+00:00',$entry['verified_at'])){$rejected[$id]='INVALID_VERIFICATION_TIME';continue;}
    $age=$now->getTimestamp()-$stamp->getTimestamp();
    if($age<0 || $age>86400){$rejected[$id]='STALE_OR_FUTURE_PRICE';continue;}
    if(!in_array($entry['quality_tier']??null,['simple','complex'],true)||($complexity==='complex'&&$entry['quality_tier']!=='complex')){$rejected[$id]='QUALITY_MISMATCH';continue;}
    if(($entry['input_per_million_micro_usd']??0)===0 || ($entry['output_per_million_micro_usd']??0)===0){$rejected[$id]='ZERO_RATE_NOT_APPROVED';continue;}
    $plan=ProviderExecutionPlan::build($prepared,$entry,$budgetMicroUsd,$reservedMicroUsd);
    $permitted=['HUMAN_PRIVACY_REVIEW_REQUIRED','LIVE_PROVIDER_AND_WALLET_NOT_CONNECTED'];
    if(in_array('BUDGET_EXCEEDED',$plan['blockers'],true)){$rejected[$id]='BUDGET_EXCEEDED';continue;}
    if(array_diff($plan['blockers'],$permitted)!==[]){$rejected[$id]='PREFLIGHT_BLOCKED';continue;}
    if(in_array('NO_EVIDENCE',$plan['blockers'],true)){$rejected[$id]='NO_EVIDENCE';continue;}
    $candidates[]=['id'=>$id,'plan'=>$plan,'entry'=>$entry];
   }catch(\InvalidArgumentException $e){$rejected[$id]='INVALID_CONFIG';}
  }
  usort($candidates,static function(array $a,array $b)use($complexity):int{
   $aTier=$a['entry']['quality_tier']===$complexity?0:1;$bTier=$b['entry']['quality_tier']===$complexity?0:1;
   return ($aTier<=>$bTier)?:($a['plan']['estimated_upper_cost_micro_usd']<=>$b['plan']['estimated_upper_cost_micro_usd'])?:strcmp($a['id'],$b['id']);
  });
  $selected=$candidates[0]??null;
  return ['status'=>$selected?'OFFLINE_ROUTE_SELECTED':'NO_ELIGIBLE_ROUTE','selection'=>$selected?['provider'=>$selected['plan']['provider'],'model'=>$selected['plan']['model'],'estimated_upper_cost_micro_usd'=>$selected['plan']['estimated_upper_cost_micro_usd'],'preflight'=>$selected['plan']]:null,'rejected'=>$rejected,'can_execute'=>false,'provider_called'=>false,'wallet_mutated'=>false,'customer_can_choose_provider'=>false,'note'=>'Internal offline planning only. Verified status is catalog metadata, not independent live price validation. Human privacy review and live billing checks remain mandatory.'];
 }
}
