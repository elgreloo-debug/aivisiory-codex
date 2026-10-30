<?php
declare(strict_types=1);
/** Offline inventory of registered factors/services. Does not certify actual execution. */
$root=dirname(__DIR__);
require_once $root.'/src/Seo/CanonicalFactorCatalog.php';
require_once $root.'/src/Seo/FactorEvidence.php';
require_once $root.'/src/Seo/HttpFactorEvidence.php';
require_once $root.'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Seo\CanonicalFactorCatalog;
use AIVisiory\Services\OfflineServiceGateway;
$catalog=CanonicalFactorCatalog::load($root.'/config/factors.json');
$gateway=new OfflineServiceGateway($root.'/config/services.json');
$readiness=$gateway->readiness();
// Discover only literal IDs passed to $add in the analyzer implementations; no inferred coverage.
$evidenceSources=['HTML_ONLY'=>'src/Seo/FactorEvidence.php','HTTP_CAPTURE'=>'src/Seo/HttpFactorEvidence.php'];
$byId=[];
foreach($evidenceSources as $source=>$relative){
 $code=file_get_contents($root.'/'.$relative);
 preg_match_all('/\$add\(\s*[\'\"]([A-P][0-9]{2})[\'\"]\s*,/',$code,$matches);
 foreach(array_unique($matches[1]) as $id){
  if(!isset($catalog[$id]))throw new RuntimeException('UNKNOWN_FACTOR_ID:'.$id);
  $byId[$id][]=['source'=>$source,'implementation'=>$relative];
 }
}
$factors=[];$mapped=0;$unmapped=0;
foreach($catalog as $id=>$row){
 $paths=$byId[$id]??[];
 if($paths)$mapped++;else $unmapped++;
 $factors[]=['id'=>$id,'category'=>$row['category'],'name'=>$row['name'],
  'implementation_state'=>$paths?'STATIC_MAPPING_FOUND_NOT_END_TO_END_VERIFIED':'NO_MAPPING_FOUND_IN_TWO_PAGE_ANALYZERS',
  'measurement_sources'=>$paths,'runtime_tested'=>false,'ui_tested'=>false,'certified'=>false,
  'next_action'=>$paths?'Verify representative positive/negative evidence, scoring and UI':'Design evidence source and implement factor-specific measurement'];
}
$services=[];$counts=[];
foreach($gateway->ids() as $id){
 $state=$readiness[$id]['state'];$counts[$state]=($counts[$state]??0)+1;
 $services[]=['id'=>$id,'offline_state'=>$state,'live_verified'=>false,'end_to_end_tested'=>false,'launch_ready'=>false,
 'next_action'=>match($state){
  'LOCAL_PROCESSOR','LOCAL_EVIDENCE_PROCESSOR'=>'Test input → calculation → report → UI with realistic fixtures',
  'BOUND_FIXTURE_ONLY'=>'Replace bounded fixture dependence with verified provider integration after API gate',
  'PREPARATION_ONLY'=>'Implement executable processor or retain preparation-only restriction',
  default=>'Implement local processor where possible; otherwise await verified connection'}];
}
ksort($counts);
$result=['version'=>'v379','generated_from'=>'project source and registries','limitations'=>[
 'Static $add mapping is NOT proof that the factor was measured on a real page.',
 'Only HTML_ONLY and HTTP_CAPTURE evidence implementations inspected; other service-specific mappings may exist.',
 'All services remain unverified end-to-end; external providers, MySQL and browser not tested.'
 ],'summary'=>['canonical_factors'=>count($factors),'static_factor_mappings'=>$mapped,'without_mapping_in_two_analyzers'=>$unmapped,'services'=>count($services),'offline_service_states'=>$counts],
 'factors'=>$factors,'services'=>$services];
if(count($factors)!==349||count($services)!==35)throw new RuntimeException('REGISTRY_COUNT_DRIFT');
$out=$argv[1]??$root.'/verification/v379/readiness_matrix.json';
if(file_put_contents($out,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n")===false)throw new RuntimeException('WRITE_FAILED');
echo json_encode($result['summary'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
