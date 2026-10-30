<?php
declare(strict_types=1);
namespace AIVisiory\Services;

/** Labels offline output so it cannot be mistaken for certified production evidence. */
final class OfflineResultMetadata {
 public static function attach(array $result,string $path):array {
  if(!preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D',$path))throw new \InvalidArgumentException('INVALID_RESULT_PATH');
  $fixture=($result['fixture_only']??false)===true
   ||in_array($result['source']??null,['MOCK_FIXTURE','DATAFORSEO_FIXTURE','GOOGLE_FIXTURE','GOOGLE_GSC_QUERY_FIXTURE','AI_PROVIDER_FIXTURE','DATAFORSEO_AI_MENTIONS_FIXTURE'],true);
  $classification=$fixture?'SYNTHETIC_FIXTURE':match($result['source']??null){
   'USER_SUPPLIED_DATA','USER_SUPPLIED_HTML'=>'USER_SUPPLIED_INPUT',
   'LOCAL_HTML_PROCESSOR','HTML_ONLY'=>'LOCAL_HTML_OBSERVATION',
   default=>'OFFLINE_UNVERIFIED',
  };
  $metadata=[
   'classification'=>$classification,
   'execution_path'=>$path,
   'verified_for_production'=>false,
   'may_be_presented_as_verified'=>false,
   'persistence_verified'=>false,
   'tenant_access_verified'=>false,
   'billing_eligible'=>false,
   'external_request_made'=>false,
   'note'=>'Offline development output; complete persistence, access-control, customer-display and recheck acceptance is pending.',
  ];
  if(isset($result['result_metadata'])){
   $existing=$result['result_metadata'];
   if(!is_array($existing))throw new \DomainException('RESULT_METADATA_CONFLICT');
   foreach(['verified_for_production','may_be_presented_as_verified','persistence_verified','tenant_access_verified','billing_eligible','external_request_made'] as $flag)if(($existing[$flag]??null)!==false)throw new \DomainException('RESULT_METADATA_CONFLICT');
   $result['billing_eligible']=false;
   return $result;
  }
  $result['result_metadata']=$metadata;
  $result['billing_eligible']=false;
  return $result;
 }
}
