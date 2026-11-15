<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageReportPresenter.php';
require_once __DIR__.'/PageReportContract.php';
require_once __DIR__.'/FactorCoverageSummary.php';
require_once __DIR__.'/FactorRecommendationRules.php';
require_once dirname(__DIR__).'/Services/LocalDuplicateContentEvaluator.php';
use AIVisiory\Services\LocalDuplicateContentEvaluator;
/** Attach B20 evidence only from snapshots already authorized and loaded by a trusted repository.
 * This class checks scope consistency, but does NOT authenticate the caller or query the database.
 */
final class ProjectScopedDuplicateReport {
 public static function attach(array $report, array $scope, array $target, array $comparisons):array {
  foreach(['tenant_id','project_id','user_id'] as $field){
   if(!is_int($scope[$field]??null)||$scope[$field]<=0)throw new \InvalidArgumentException('INVALID_PROJECT_SCOPE');
  }
  if(($report['source']??null)!=='LIVE_HTML'||!is_array($report['canonical_factor_report']['factors']??null))throw new \InvalidArgumentException('INVALID_PAGE_REPORT');
  if(!is_array($target)||!is_string($target['url']??null)||!is_string($target['text']??null))throw new \InvalidArgumentException('INVALID_TARGET_SNAPSHOT');
  self::assertScope($target,$scope);
  if(($report['url']??null)!==$target['url'])throw new \DomainException('TARGET_URL_MISMATCH');
  if(!array_is_list($comparisons)||count($comparisons)>25||$comparisons===[])throw new \InvalidArgumentException('INVALID_COMPARISON_SNAPSHOTS');
  foreach($comparisons as $item){if(!is_array($item))throw new \InvalidArgumentException('INVALID_COMPARISON_SNAPSHOT');self::assertScope($item,$scope);}
  $result=LocalDuplicateContentEvaluator::compare($target['url'],$target['text'],$comparisons);
  $factor=&$report['canonical_factor_report']['factors']['B20'];
  if(!is_array($factor))throw new \DomainException('MISSING_B20_FACTOR');
  if(($factor['status']??null)!=='NOT_MEASURED')throw new \DomainException('B20_ALREADY_MEASURED');
  $factor['status']=$result['factor_status'];
  $factor['source']='PROJECT_SCOPED_TEXT_SNAPSHOTS';
  $factor['evidence']=['normalization_version'=>$result['normalization_version'],'method_version'=>$result['method_version'],'compared_pages'=>$result['result']['compared_pages'],
   'target_token_count'=>$result['result']['target_token_count'],
   'target_shingle_count'=>$result['result']['target_shingle_count'],
   'review_candidates'=>count(array_filter($result['result']['comparisons'],static fn(array $row):bool=>$row['review_candidate'])),
   'comparisons'=>$result['result']['comparisons']];
  $factor['limitation']=implode(' ',$result['limitations']);
  $factor['recommendation']=$result['factor_status']==='NEEDS_REVIEW'
   ? ['type'=>'EVIDENCE_BASED_REVIEW','text'=>'Review similar pages within this project and decide whether consolidation, distinct content, or canonicalization is appropriate.',
      'claim'=>'REVIEW_REQUIRED','priority'=>'UNASSESSED','trigger'=>['field'=>'review_candidates','count'=>$factor['evidence']['review_candidates']]]
   : ['type'=>'COLLECT_EVIDENCE','text'=>'Review cross-page text evidence in context; this comparison does not establish Google indexing or penalties.', 'claim'=>'UNVERIFIED','priority'=>'UNASSESSED'];
  $counts=['OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>0];
  foreach($report['canonical_factor_report']['factors'] as $entry){$status=$entry['status']??null;if(!isset($counts[$status??'']))throw new \DomainException('INVALID_FACTOR_STATUS');$counts[$status]++;}
  $report['canonical_factor_report']['counts']=$counts;
  $report['canonical_factor_report']['measured_count']=$counts['OBSERVED']+$counts['NEEDS_REVIEW'];
  $report['canonical_factor_report']['sources'][]='PROJECT_SCOPED_TEXT_SNAPSHOTS';
  $report['factor_coverage_summary']=FactorCoverageSummary::build($report['canonical_factor_report']);
  $report['actionable_summary']=PageReportPresenter::build($report);
  $report['cross_page_evidence']=['normalization_version'=>$result['normalization_version'],'method_version'=>$result['method_version'],'factor_id'=>'B20','source'=>$result['source'],'status'=>$result['status'],'scope_verified'=>'CALLER_SUPPLIED_SCOPE_MATCH_ONLY',
   'comparison_count'=>$result['result']['compared_pages'],'limitations'=>$result['limitations']];
  PageReportContract::assertConsistent($report);
  return $report;
 }
 private static function assertScope(array $snapshot,array $scope):void {
  foreach(['tenant_id','project_id','user_id'] as $field){
   if(!is_int($snapshot[$field]??null)||$snapshot[$field]!==$scope[$field])throw new \DomainException('CROSS_PROJECT_SNAPSHOT_REJECTED');
  }
 }
}
