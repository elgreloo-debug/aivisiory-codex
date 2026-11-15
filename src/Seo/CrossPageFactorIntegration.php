<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageReportContract.php';
require_once __DIR__.'/FactorCoverageSummary.php';
require_once __DIR__.'/PageReportPresenter.php';
/** Maps existing local service evidence to exact canonical IDs without asserting rankings. */
final class CrossPageFactorIntegration {
 public static function attach(array $report,?array $cannibalization=null,?array $contentGap=null):array {
  if(($report['source']??null)!=='LIVE_HTML'||!is_array($report['canonical_factor_report']['factors']??null))throw new \InvalidArgumentException('INVALID_PAGE_REPORT');
  $factors=&$report['canonical_factor_report']['factors'];
  if($cannibalization!==null){
   if(($cannibalization['service']??null)!=='cannibalization'||($cannibalization['source']??null)!=='USER_SUPPLIED_KEYWORD_TARGETS'||!is_int($cannibalization['result']['overlap_count']??null))throw new \InvalidArgumentException('INVALID_CANNIBALIZATION_EVIDENCE');
   $count=$cannibalization['result']['overlap_count'];
   self::set($factors,'B26',$count,'USER_SUPPLIED_KEYWORD_TARGETS','Review pages targeting the same keywords and verify intent and GSC query performance before consolidating.');
   $overlaps=$cannibalization['result']['overlaps']??[];
   if(!is_array($overlaps)||($overlaps!==[]&&count($overlaps)!==$count))throw new \InvalidArgumentException('INVALID_CANNIBALIZATION_OVERLAPS');
   $intentCounts=['SAME_DECLARED_INTENT'=>0,'DIFFERENT_DECLARED_INTENTS'=>0,'INSUFFICIENT_INTENT_DATA'=>0];
   foreach($overlaps as $overlap){$status=$overlap['declared_intent_status']??'INSUFFICIENT_INTENT_DATA';if(!isset($intentCounts[$status]))throw new \InvalidArgumentException('INVALID_DECLARED_INTENT');$intentCounts[$status]++;}
   if($overlaps!==[])$factors['B26']['evidence']['declared_intent_breakdown']=$intentCounts;
   $factors['B26']['evidence']['normalization_version']=$cannibalization['normalization_version']??'LEGACY_UNSPECIFIED';
   $factors['B26']['evidence']['intent_source']='USER_DECLARED_NOT_VERIFIED';

  }
  if($contentGap!==null){
   if(($contentGap['service']??null)!=='content_gaps'||($contentGap['source']??null)!=='USER_SUPPLIED_DATA'||($contentGap['result']['target_url']??null)!==($report['url']??null)||!is_int($contentGap['result']['gap_count']??null))throw new \InvalidArgumentException('INVALID_CONTENT_GAP_EVIDENCE');
   $count=$contentGap['result']['gap_count'];
   self::set($factors,'B27',$count,'USER_SUPPLIED_DATA','Check the relevance and search demand of competitor keywords before creating content.');
   $clusters=$contentGap['result']['lexical_clusters']??[];
   if(!is_array($clusters))throw new \InvalidArgumentException('INVALID_GAP_CLUSTERS');
   $factors['B27']['evidence']['normalization_version']=$contentGap['normalization_version']??'LEGACY_UNSPECIFIED';
   $factors['B27']['evidence']['lexical_cluster_count']=count($clusters);
   $factors['B27']['evidence']['cluster_method']='FIRST_TWO_TOKENS_NOT_SEMANTIC';

  }
  $counts=['OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>0];
  foreach($factors as $factor){$status=$factor['status']??null;if(!isset($counts[$status??'']))throw new \DomainException('INVALID_FACTOR_STATUS');$counts[$status]++;}
  $report['canonical_factor_report']['counts']=$counts;
  $report['canonical_factor_report']['measured_count']=$counts['OBSERVED']+$counts['NEEDS_REVIEW'];
  $report['canonical_factor_report']['sources']=array_values(array_unique(array_merge($report['canonical_factor_report']['sources']??[],array_filter([$cannibalization!==null?'USER_SUPPLIED_KEYWORD_TARGETS':null,$contentGap!==null?'USER_SUPPLIED_DATA':null]))));
  $report['factor_coverage_summary']=FactorCoverageSummary::build($report['canonical_factor_report']);
  $report['actionable_summary']=PageReportPresenter::build($report);
  PageReportContract::assertConsistent($report);
  return $report;
 }
 private static function set(array &$factors,string $id,int $count,string $source,string $advice):void {
  if($count<0||!isset($factors[$id])||($factors[$id]['status']??null)!=='NOT_MEASURED')throw new \DomainException('FACTOR_ALREADY_MEASURED_OR_INVALID');
  $factors[$id]['status']=$count>0?'NEEDS_REVIEW':'OBSERVED';
  $factors[$id]['source']=$source;
  $factors[$id]['evidence']=['candidate_count'=>$count,'ranking_verified'=>false];
  $factors[$id]['limitation']='Only supplied keyword targets were compared; no search performance or ranking evidence.';
  $factors[$id]['recommendation']=$count>0?['type'=>'EVIDENCE_BASED_REVIEW','text'=>$advice,'claim'=>'REVIEW_REQUIRED','priority'=>'UNASSESSED','trigger'=>['field'=>'candidate_count','count'=>$count]]:['type'=>'COLLECT_EVIDENCE','text'=>'No candidates in supplied evidence; this does not establish absence of SEO issues.','claim'=>'UNVERIFIED','priority'=>'UNASSESSED'];
 }
}
