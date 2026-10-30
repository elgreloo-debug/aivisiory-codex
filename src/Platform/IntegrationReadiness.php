<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
/** Offline audit of all registered services. No credentials, network or billing. */
final class IntegrationReadiness {
 public static function report(array $services,array $contracts,array $aiSupported):array {
  $ids=[];$contractMap=[];$issues=[];$rows=[];
  foreach($contracts as $contract){$id=$contract['id']??null;if(!is_string($id)||isset($contractMap[$id])){$issues[]='DUPLICATE_OR_INVALID_CONTRACT';continue;}$contractMap[$id]=$contract;}
  foreach($services as $service){
   $id=$service['id']??null;
   if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_]*$/D',$id)||isset($ids[$id])){$issues[]='DUPLICATE_OR_INVALID_SERVICE';continue;}
   $ids[$id]=true;$contract=$contractMap[$id]??null;$blockers=[];
   if(!$contract)$blockers[]='EXECUTION_CONTRACT_MISSING';
   $sources=$service['sources']??[];
   if(!is_array($sources)||!$sources)$blockers[]='SOURCE_MAPPING_MISSING';
   $providers=$contract['execution']['providers']??[];
   if(!is_array($providers)||!$providers)$blockers[]='PROVIDER_EXECUTION_MAPPING_MISSING';
   $mapped=[];foreach($providers as $provider){$name=$provider['id']??null;if(is_string($name))$mapped[]=$name;}
   foreach($sources as $source)if(is_string($source)&&!in_array($source,$mapped,true))$blockers[]='UNMAPPED_SOURCE:'.$source;
   if(($contract['request']['tenant_scope']??'')==='')$blockers[]='TENANT_SCOPE_MISSING';
   if(($contract['response']['schema_id']??null)!==($service['output_contract']??null))$blockers[]='OUTPUT_SCHEMA_MISMATCH';
   if(!isset($contract['execution']['cost']))$blockers[]='COST_POLICY_MISSING';
   if(!isset($contract['execution']['cache']))$blockers[]='CACHE_POLICY_MISSING';
   $blockers[]='LIVE_PROVIDER_NOT_VERIFIED';$blockers[]='END_TO_END_NOT_VERIFIED';
   $rows[]=['id'=>$id,'offline_ai_supported'=>in_array($id,$aiSupported,true),'sources'=>$sources,'mapped_providers'=>$mapped,'contract_complete'=>count($blockers)===2,'launch_ready'=>false,'blockers'=>array_values(array_unique($blockers))];
  }
  foreach($contractMap as $id=>$contract)if(!isset($ids[$id]))$issues[]='ORPHAN_CONTRACT:'.$id;
  foreach($aiSupported as $id)if(!isset($ids[$id]))$issues[]='ORPHAN_AI_SERVICE:'.$id;
  return ['mode'=>'OFFLINE_READINESS_AUDIT','service_count'=>count($rows),'contract_count'=>count($contractMap),'launch_ready_count'=>0,'services'=>$rows,'global_issues'=>array_values(array_unique($issues)),'api_called'=>false,'customer_charged'=>false];
 }
}
