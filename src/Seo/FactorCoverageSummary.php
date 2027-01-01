<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Honest, deterministic breakdown of measured vs unavailable SEO factor evidence. */
final class FactorCoverageSummary {
 public const MEASURED_SOURCES=['HTML_ONLY','HTTP_CAPTURE','PROJECT_SCOPED_TEXT_SNAPSHOTS','USER_SUPPLIED_KEYWORD_TARGETS','USER_SUPPLIED_DATA','USER_SUPPLIED_PROJECT_PAGE_LINKS'];
 public static function build(array $report): array {
  if (($report['canonical_total'] ?? null) !== 349 || !is_array($report['factors'] ?? null) || count($report['factors']) !== 349) {
   throw new \InvalidArgumentException('INVALID_FACTOR_REPORT');
  }
  $categories=[];$sources=[];$review=[];$total=['OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>0];
  foreach ($report['factors'] as $id=>$factor) {
   if (!is_array($factor) || ($factor['factor_id']??null)!==$id || !is_string($factor['category']??null) || !isset($total[$factor['status']??''])) {
    throw new \InvalidArgumentException('INVALID_FACTOR_ROW');
   }
   $status=$factor['status'];$category=$factor['category'];
   if (!isset($categories[$category])) $categories[$category]=['total'=>0,'OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>0];
   $categories[$category]['total']++;$categories[$category][$status]++;$total[$status]++;
   if ($status!=='NOT_MEASURED') {
    $source=$factor['source']??null;
    if (!in_array($source,self::MEASURED_SOURCES,true))throw new \InvalidArgumentException('INVALID_MEASURED_SOURCE');
    $sources[$source]=($sources[$source]??0)+1;
   }
   if ($status==='NEEDS_REVIEW') {
    $recommendation=$factor['recommendation']??null;
    $review[]=['factor_id'=>$id,'category'=>$category,'name'=>$factor['name']??$id,'recommendation'=>is_array($recommendation)?($recommendation['text']??'Review evidence'):'Review evidence'];
   }
  }
  if (array_sum($total)!==349)throw new \LogicException('FACTOR_COUNT_MISMATCH');
  ksort($categories);ksort($sources);
  return [
   'canonical_total'=>349,'measured_total'=>$total['OBSERVED']+$total['NEEDS_REVIEW'],
   'unmeasured_total'=>$total['NOT_MEASURED'],'status_counts'=>$total,
   'by_category'=>$categories,'by_source'=>$sources,
   'review_count'=>count($review),'review_items'=>$review,
   'certified_count'=>0,
   'disclaimer'=>'Observed measurements and review flags are not proof of ranking impact or full factor certification.',
  ];
 }
}
