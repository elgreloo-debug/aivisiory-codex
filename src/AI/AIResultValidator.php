<?php
declare(strict_types=1);
namespace AIVisiory\AI;
/** Validates a future provider response against the exact evidence sent to the model.
 * Validation is NOT a claim that a provider was contacted or its assertions are true. */
final class AIResultValidator {
 public const VERSION='ai-evidence-contract-20261110';
 public static function validate(array $prepared, string $json):array {
  if(($prepared['execution_mode']??null)!=='OFFLINE_PREPARATION'||!in_array($prepared['service_id']??null,OfflineAIService::SUPPORTED,true))throw new \InvalidArgumentException('Invalid preparation contract');
  if(strlen($json)>131072)throw new \InvalidArgumentException('Response too large');
  try{$data=json_decode($json,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \InvalidArgumentException('Invalid JSON',0,$e);}
  // Both Groq JSON-object mode and Claude use the same canonical {findings:[...]} contract.
  // Reject unknown envelope keys and legacy bare arrays rather than silently changing the schema.
  if(!is_array($data)||array_is_list($data)||array_keys($data)!==['findings']||!is_array($data['findings'])||!array_is_list($data['findings'])||count($data['findings'])>30)throw new \InvalidArgumentException('Expected findings object with a list of at most 30 findings');
  $data=$data['findings'];
  $allowed=[];foreach(($prepared['facts']??[]) as $i=>$fact){if(!is_array($fact)||!isset($fact['source'],$fact['field'],$fact['observed_at']))throw new \InvalidArgumentException('Invalid facts');$allowed['fact_'.$i]=true;}
  $out=[];
  foreach($data as $finding){
   if(!is_array($finding)||array_is_list($finding)||count($finding)!==5||array_diff(array_keys($finding),['finding','evidence_refs','confidence','recommendation','verification_method']))throw new \InvalidArgumentException('Invalid finding');
   foreach(['finding','recommendation','verification_method'] as $key){if(!isset($finding[$key])||!is_string($finding[$key])||trim($finding[$key])===''||strlen($finding[$key])>4000||!preg_match('//u',$finding[$key])||str_contains($finding[$key],"\0"))throw new \InvalidArgumentException('Invalid '.$key);}
   if(!isset($finding['confidence'])||!is_string($finding['confidence'])||!in_array($finding['confidence'],['LOW','MEDIUM','HIGH'],true))throw new \InvalidArgumentException('Invalid confidence');
   if(!isset($finding['evidence_refs'])||!is_array($finding['evidence_refs'])||!array_is_list($finding['evidence_refs'])||count($finding['evidence_refs'])<1||count($finding['evidence_refs'])>20)throw new \InvalidArgumentException('Missing evidence references');
   foreach($finding['evidence_refs'] as $ref){if(!is_string($ref)||!isset($allowed[$ref]))throw new \InvalidArgumentException('Unknown evidence reference');}
   $out[]=['finding'=>trim($finding['finding']),'evidence_refs'=>array_values(array_unique($finding['evidence_refs'])),'confidence'=>$finding['confidence'],'recommendation'=>trim($finding['recommendation']),'verification_method'=>trim($finding['verification_method'])];
  }
  return ['validation_version'=>self::VERSION,'service_id'=>$prepared['service_id'],'validation'=>'SCHEMA_AND_EVIDENCE_REFS_ONLY','provider_verified'=>false,'facts_verified_externally'=>false,'findings'=>$out,'count'=>count($out)];
 }
}
