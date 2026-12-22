<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/FactorRecommendationRules.php';

/** Canonical 349-factor registry with conservative evidence and recommendation contracts.
 * A catalog entry is NOT an implemented or certified algorithm.
 */
final class CanonicalFactorCatalog {
 public const VERSION = 'canonical-factor-catalog-v313';
 private const ALLOWED_STATUSES = ['OBSERVED', 'NEEDS_REVIEW', 'NOT_MEASURED'];
 public static function load(string $registryPath): array {
  $raw = @file_get_contents($registryPath);
  if ($raw === false) throw new \RuntimeException('FACTOR_REGISTRY_UNAVAILABLE');
  $rows = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
  if (!is_array($rows) || count($rows) !== 349 || !array_is_list($rows)) throw new \DomainException('FACTOR_REGISTRY_INVALID_COUNT');
  $out = [];
  foreach ($rows as $row) {
   if (!is_array($row)) throw new \DomainException('FACTOR_REGISTRY_INVALID_ROW');
   $id = $row['ID'] ?? null;
   if (!is_string($id) || !preg_match('/^[A-P][0-9]{2}$/D', $id) || isset($out[$id])) throw new \DomainException('FACTOR_REGISTRY_DUPLICATE_OR_INVALID_ID');
   foreach (['Category', 'Factor'] as $field) if (!is_string($row[$field] ?? null) || trim($row[$field]) === '') throw new \DomainException('FACTOR_REGISTRY_MISSING_FIELD');
   $out[$id] = ['factor_id' => $id, 'category' => $row['Category'], 'name' => $row['Factor']];
  }
  return $out;
 }
 /** Merge trusted analyzer observations with the canonical registry. Missing evidence stays NOT_MEASURED. */
 public static function report(array $registry, array $observations): array {
  if (count($registry) !== 349) throw new \InvalidArgumentException('INVALID_CANONICAL_REGISTRY');
  $factors = $observations['factors'] ?? [];
  if (!is_array($factors)) throw new \InvalidArgumentException('INVALID_OBSERVATIONS');
  foreach ($factors as $id => $item) {
   if (!isset($registry[$id]) || !is_array($item) || ($item['factor_id'] ?? null) !== $id || !in_array($item['status'] ?? null, self::ALLOWED_STATUSES, true) || !isset($item['evidence']) || !is_array($item['evidence']) || ($item['status']!=='NOT_MEASURED' && !$item['evidence']) || !is_string($item['source'] ?? null) || !in_array($item['source'], ['HTML_ONLY', 'HTTP_CAPTURE', 'USER_IMPORTED_DATA'], true) || (isset($item['limitation']) && !is_string($item['limitation']))) throw new \InvalidArgumentException('UNTRUSTED_FACTOR_OBSERVATION');
  }
  $out = []; $counts = ['OBSERVED'=>0, 'NEEDS_REVIEW'=>0, 'NOT_MEASURED'=>0];
  foreach ($registry as $id => $row) {
   $item = $factors[$id] ?? null;
   $status = $item['status'] ?? 'NOT_MEASURED';
   $counts[$status]++;
   $recommendation=FactorRecommendationRules::forFactor($id,$status,is_array($item['evidence']??null)?$item['evidence']:[])??self::recommendation($row['name'],$status);
   // The factor hint is not a revenue forecast. Unknown planning dimensions stay explicit.
   $recommendation['business_impact']=['traffic'=>null,'conversion'=>null,'revenue'=>null,'status'=>'NOT_ESTIMATED'];
   $recommendation['estimated_effort']=['level'=>'NOT_ASSESSED','cost'=>null];
   $recommendation['confidence']=['value'=>null,'status'=>'NOT_ASSESSED'];
   $recommendation['confidence_status']='NOT_ASSESSED';
   $recommendation['priority_inputs']=['confidence'=>'NOT_ASSESSED','dependencies'=>['status'=>'NOT_ASSESSED','items'=>[]],'dependencies_status'=>'NOT_ASSESSED','estimated_cost'=>null,'estimated_cost_status'=>'NOT_ASSESSED'];
   $recommendation['cost_basis']=['status'=>'UNKNOWN_NOT_ZERO','currency'=>null,'amount'=>null,'source'=>null];
   $recommendation['recommendation_id']='factor-recommendation-'.$id;
   $recommendation['current_status']='OPEN';
   $recommendation['data_source']=$item['source']??null;
   $recommendation['evidence_source']=['source'=>$item['source']??null,'observed_at'=>null,'scope'=>'CANONICAL_FACTOR_OBSERVATION'];
   $recommendation['created_at']=null;
   $recommendation['updated_at']=null;
   $recommendation['analysis_version']=self::VERSION;
   $recommendation['verification_method']='RECHECK_COMPARABLE_SOURCE_SCOPE_AND_VERSION';
   $recommendation['recommendation_contract_version']='recommendation-contract-v505-static';
   $out[$id] = $row + [
    'status' => $status,
    'source' => $item['source'] ?? null,
    'evidence' => $item['evidence'] ?? [],
    'limitation' => $item['limitation'] ?? 'No validated factor-specific measurement is available.',
    'recommendation' => $recommendation,
    'certified' => false,
   ];
  }
  return ['version'=>self::VERSION, 'canonical_total'=>349, 'counts'=>$counts, 'certified'=>0, 'factors'=>$out];
 }
 /** Combine evidence from independent trusted analyzers; collisions must be resolved explicitly. */
 public static function mergeObservations(array ...$sources): array {
  $combined=[];
  foreach ($sources as $source) {
   if (!is_array($source['factors'] ?? null)) throw new \InvalidArgumentException('INVALID_FACTOR_SOURCE');
   foreach ($source['factors'] as $id=>$observation) {
    if (!is_string($id) || isset($combined[$id])) throw new \DomainException('FACTOR_SOURCE_COLLISION');
    if (!is_array($observation) || ($observation['factor_id'] ?? null)!==$id || ($observation['source'] ?? null)!==($source['source'] ?? null)) throw new \InvalidArgumentException('INVALID_FACTOR_OBSERVATION');
    $combined[$id]=$observation;
   }
  }
  return ['factors'=>$combined];
 }
 private static function recommendation(string $name, string $status): array {
  if ($status === 'NOT_MEASURED') return [
   'type'=>'COLLECT_EVIDENCE', 'text'=>'Collect and validate a reliable source for: '.$name.'.',
   'claim'=>'UNVERIFIED', 'priority'=>'UNASSESSED'];
  if ($status === 'NEEDS_REVIEW') return [
   'type'=>'MANUAL_REVIEW', 'text'=>'Review the observed evidence for: '.$name.'. Verify relevance and correct confirmed issues.',
   'claim'=>'REVIEW_REQUIRED', 'priority'=>'UNASSESSED'];
  return [
   'type'=>'VERIFY_CONTEXT', 'text'=>'Check whether the observed signal is sufficient for: '.$name.'.',
   'claim'=>'OBSERVATION_ONLY', 'priority'=>'UNASSESSED'];
 }
}
