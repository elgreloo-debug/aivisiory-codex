<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/FactorCoverageSummary.php';
require_once __DIR__.'/ComparisonUrl.php';
require_once __DIR__.'/PageReportPresenter.php';
require_once __DIR__.'/PageReportContract.php';
/** Graph is a selected-page sample, not a verified crawl. */
final class ProjectGraphFactorIntegration {
 public static function attach(array $report,array $graph):array {
  if(($report['source']??null)!=='LIVE_HTML'||!is_array($report['canonical_factor_report']['factors']??null)||($graph['service']??null)!=='internal_linking'||($graph['source']??null)!=='USER_SUPPLIED_PROJECT_PAGE_LINKS')throw new \InvalidArgumentException('INVALID_GRAPH_REPORT');
  $target=$report['url']??null;$out=$graph['result']['outgoing_links']??null;$in=$graph['result']['incoming_links']??null;
  if(!is_string($target)||!is_array($out)||!is_array($in))throw new \InvalidArgumentException('INVALID_GRAPH_EVIDENCE');
  // E01 is already measured from HTML; append sampled graph evidence without overwriting it.
  $f=&$report['canonical_factor_report']['factors']['E01'];if(!is_array($f))throw new \DomainException('E01_MISSING');
  $targetKey=ComparisonUrl::key($target);$graphKeys=[];foreach(($graph['result']['incoming_links']??[]) as $url=>$count)$graphKeys[ComparisonUrl::key((string)$url)]=true;if(!isset($graphKeys[$targetKey]))throw new \DomainException('TARGET_NOT_IN_GRAPH');
  $r=$graph['result'];
  // A loop remains useful for cycle diagnostics but is not a path from or to another page.
  $incomingCount=$in[$targetKey]??null;
  $outgoingCount=$out[$targetKey]??null;
  if(!is_int($incomingCount)||!is_int($outgoingCount))throw new \DomainException('INVALID_A19_GRAPH_EVIDENCE');
  $selfLink=false;
  foreach($r['edges']??[] as $edge){
   if($edge['from']===$edge['to']&&ComparisonUrl::key($edge['from'])===$targetKey){
    $selfLink=true;
    --$incomingCount;
    --$outgoingCount;
    break;
   }
  }
  if($incomingCount<0||$outgoingCount<0)throw new \DomainException('INVALID_A19_GRAPH_EVIDENCE');
  $f['site_graph_sample']=['scope'=>'SELECTED_PROJECT_PAGES_ONLY','page_count'=>$r['page_count'],'edge_count'=>$r['edge_count'],
    'zero_incoming_in_sample'=>$incomingCount===0,'zero_outgoing_in_sample'=>$outgoingCount===0,'sitewide_orphan_verified'=>false];
  $depth=$r['depth_from_root'][$targetKey]??null;
  $unreachable=in_array($targetKey,array_map([ComparisonUrl::class,'key'],$r['unreachable_from_root']??[]),true);
  $components=$r['connected_components']??[];
  $f['site_graph_sample']['depth_from_explicit_root']=is_int($depth)?$depth:null;
  $path=$r['shortest_paths_from_root'][$targetKey]??null;
  if($path!==null&&(!is_array($path)||count($path)!==$depth+1||end($path)!==$targetKey))throw new \DomainException('INVALID_GRAPH_PATH');
  $f['site_graph_sample']['shortest_path_from_explicit_root']=$path;

  $f['site_graph_sample']['unreachable_from_explicit_root']=($r['root_url']??null)!==null?$unreachable:null;
  $f['site_graph_sample']['connected_component_count']=is_array($components)?count($components):null;
  $f['site_graph_sample']['strong_component_count']=$r['directed_graph_diagnostics']['strong_component_count']??null;
  $f['site_graph_sample']['cyclic_group_count']=$r['directed_graph_diagnostics']['cyclic_group_count']??null;
  $f['site_graph_sample']['root_provided']=($r['root_url']??null)!==null;
  $needsReview=$unreachable||is_int($depth)&&$depth>3||($f['site_graph_sample']['zero_incoming_in_sample']??false);
  if($needsReview&&($f['status']??null)==='OBSERVED'){
   $f['status']='NEEDS_REVIEW';
   $f['recommendation']=['type'=>'EVIDENCE_BASED_REVIEW','text'=>'Review internal paths to this page: verify navigation from the selected root, add relevant contextual links where appropriate, and recheck the sampled graph.','claim'=>'REVIEW_REQUIRED','priority'=>'UNASSESSED','trigger'=>['field'=>'sample_graph_depth_or_reachability','count'=>1]];
  }
  // A19 (Orphan pages) is measured only for the supplied graph sample. Never
  // turn a selected-page zero-incoming result into a site-wide orphan claim.
  $orphan=&$report['canonical_factor_report']['factors']['A19'];
  if(!is_array($orphan??null)||($orphan['status']??null)!=='NOT_MEASURED')throw new \DomainException('A19_ALREADY_MEASURED_OR_MISSING');
  $orphan['status']=$incomingCount===0?'NEEDS_REVIEW':'OBSERVED';
  $orphan['source']='USER_SUPPLIED_PROJECT_PAGE_LINKS';
  $provenance=$graph['snapshot_provenance']??null;
  if(!is_array($provenance)||!is_array($provenance['captured_at_by_url']??null)||count($provenance['captured_at_by_url'])!==($r['page_count']??null))throw new \DomainException('A19_SNAPSHOT_PROVENANCE_REQUIRED');
  $orphan['evidence']=['selected_sample_page_count'=>$r['page_count'],'selected_sample_incoming_links'=>$incomingCount,
    'self_links_excluded'=>true,'has_self_link'=>$selfLink,'zero_incoming_in_selected_sample'=>$incomingCount===0,'sitewide_orphan_verified'=>false,'link_snapshot_provenance'=>$provenance];
  $orphan['limitation']='Only explicitly supplied project pages and links were compared. A zero incoming-link count applies to this sample; it does not prove the page is orphaned across the full site.';
  $orphan['recommendation']=$incomingCount===0
   ?['type'=>'EVIDENCE_BASED_REVIEW','text'=>'Review whether this page should be reachable from other selected pages. Add a relevant contextual internal link where appropriate, then recheck the same authorized page sample.','claim'=>'REVIEW_REQUIRED','priority'=>'UNASSESSED','trigger'=>['field'=>'selected_sample_incoming_links','count'=>0]]
   :['type'=>'VERIFY_CONTEXT','text'=>'The selected page sample contains incoming internal links. This does not establish site-wide discoverability or crawlability.','claim'=>'OBSERVATION_ONLY','priority'=>'UNASSESSED'];
  unset($orphan);
  // The graph only covers the supplied project-page sample; no site-wide orphan claim.
  $counts=['OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>0];
  foreach($report['canonical_factor_report']['factors'] as $factor){$status=$factor['status']??null;if(!isset($counts[$status??'']))throw new \DomainException('INVALID_FACTOR_STATUS');$counts[$status]++;}
  $report['canonical_factor_report']['counts']=$counts;
  $report['canonical_factor_report']['measured_count']=$counts['OBSERVED']+$counts['NEEDS_REVIEW'];
  $report['canonical_factor_report']['sources']=array_values(array_unique(array_merge($report['canonical_factor_report']['sources']??[],['USER_SUPPLIED_PROJECT_PAGE_LINKS'])));
  $report['internal_link_graph']=$graph;
  $report['factor_coverage_summary']=FactorCoverageSummary::build($report['canonical_factor_report']);
  $report['actionable_summary']=PageReportPresenter::build($report);
  PageReportContract::assertConsistent($report);
  return $report;
 }
}
