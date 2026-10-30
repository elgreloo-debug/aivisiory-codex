<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/CanonicalFactorCatalog.php';
require_once __DIR__.'/HttpFactorEvidence.php';
/** Assemble verified local observations; never infer HTTP timing or headers from HTML. */
final class FactorReportAssembler {
 public static function build(array $htmlEvidence, ?array $httpCapture=null, ?string $registryPath=null):array {
  // A caller must not impersonate a trusted HTML analyzer or supply HTTP factors.
  if (($htmlEvidence['source'] ?? null) !== 'HTML_ONLY' || !is_array($htmlEvidence['factors'] ?? null)) {
   throw new \InvalidArgumentException('HTML_EVIDENCE_REQUIRED');
  }
  foreach ($htmlEvidence['factors'] as $id => $observation) {
   if (!is_string($id) || !preg_match('/^[A-P][0-9]{2}$/D', $id) || !is_array($observation) || ($observation['factor_id'] ?? null) !== $id || ($observation['source'] ?? null) !== 'HTML_ONLY') {
    throw new \InvalidArgumentException('INVALID_HTML_FACTOR_SOURCE');
   }
  }
  $registry=CanonicalFactorCatalog::load($registryPath??dirname(__DIR__,2).'/config/factors.json');
  $sources=[$htmlEvidence];
  if($httpCapture!==null)$sources[]=HttpFactorEvidence::fromCapture($httpCapture);
  $merged=CanonicalFactorCatalog::mergeObservations(...$sources);
  $report=CanonicalFactorCatalog::report($registry,$merged);
  $report['sources']=array_values(array_map(static fn(array $s):string=>(string)($s['source']??'HTML_ONLY'),$sources));
  $report['measured_count']=$report['counts']['OBSERVED']+$report['counts']['NEEDS_REVIEW'];
  return $report;
 }
}
