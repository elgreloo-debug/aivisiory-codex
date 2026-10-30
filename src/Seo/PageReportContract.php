<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Validate that a unified page report does not silently lose factor findings or invent coverage. */
final class PageReportContract {
 public static function assertConsistent(array $report):void {
  $factor=$report['canonical_factor_report']??null;
  $coverage=$report['factor_coverage_summary']??null;
  $actions=$report['actionable_summary']??null;
  if(!is_array($factor)||!is_array($coverage)||!is_array($actions))throw new \InvalidArgumentException('REPORT_SECTIONS_MISSING');
  if(($factor['canonical_total']??null)!==349||!is_array($factor['factors']??null)||count($factor['factors'])!==349)throw new \DomainException('FACTOR_CATALOG_INCOMPLETE');
  $counts=['OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>0];
  foreach($factor['factors'] as $id=>$item){
   if(!is_array($item)||($item['factor_id']??null)!==$id||!isset($counts[$item['status']??'']))throw new \DomainException('INVALID_FACTOR_STATUS');
   $counts[$item['status']]++;
  }
  if(($factor['counts']??null)!==$counts||($coverage['status_counts']??null)!==$counts||($coverage['measured_total']??null)!==$counts['OBSERVED']+$counts['NEEDS_REVIEW']||($coverage['unmeasured_total']??null)!==$counts['NOT_MEASURED'])throw new \DomainException('FACTOR_COVERAGE_MISMATCH');
  $findings=$actions['findings']??null;$plan=$actions['action_plan']??null;
  if(!is_array($findings)||!is_array($plan)||count($findings)!==count($plan))throw new \DomainException('ACTION_PLAN_MISMATCH');
  $priorities=['critical'=>0,'high'=>0,'medium'=>0,'low'=>0];$seen=[];
  foreach($findings as $i=>$finding){
   $id=$finding['id']??null;$priority=$finding['priority']??null;
   if(!is_string($id)||isset($seen[$id])||!isset($priorities[$priority??'']))throw new \DomainException('INVALID_ACTION_FINDING');
   $seen[$id]=true;$priorities[$priority]++;
   if(($plan[$i]['step']??null)!==$i+1||($plan[$i]['finding_id']??null)!==$id||($plan[$i]['priority']??null)!==$priority)throw new \DomainException('ACTION_PLAN_LINK_MISMATCH');
   if(str_starts_with($id,'factor_')){
    $factorId=substr($id,7);
    if(($factor['factors'][$factorId]['status']??null)!=='NEEDS_REVIEW')throw new \DomainException('UNMEASURED_FACTOR_ACTION');
   }
  }
  if(($actions['priorities']??null)!==$priorities||($actions['completion']['total']??null)!==count($findings)||($actions['completion']['remaining']??null)!==count($findings)||($actions['next_action']??null)!==($findings[0]['recommendation']??null))throw new \DomainException('ACTION_SUMMARY_MISMATCH');
 }
}
