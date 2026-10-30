<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/RecommendationTimeline.php';
/** Pure aggregation of already-authorized, persisted URL histories. No provider calls. */
final class ProjectEffectiveness {
 /** @param array<string,array<int,array>> $histories URL => chronological snapshots */
 public static function summarize(array $histories):array {
  $totals=['analyzed_urls'=>0,'comparable_urls'=>0,'current_open_issues'=>0,'verified_resolved'=>0,'recurring_issues'=>0,'first_seen_in_window'=>0,'not_comparable'=>0];
  $pages=[];
  foreach($histories as $url=>$snapshots){
   if(!is_string($url)||$url===''||!is_array($snapshots)||count($snapshots)>100)throw new \InvalidArgumentException('INVALID_HISTORY');
   if(!$snapshots)continue;
   $seen=[];$fixed=[];$recurring=[];$previous=null;$latest=[];
   foreach($snapshots as $snapshot){
    if(!is_array($snapshot)||!is_array($snapshot['report']??null)||($snapshot['report']['source']??null)!=='LIVE_HTML'||!is_array($snapshot['report']['checks']??null))throw new \InvalidArgumentException('INVALID_SNAPSHOT');
    if(isset($snapshot['report']['url'])&&$snapshot['report']['url']!==$url)throw new \InvalidArgumentException('REPORT_URL_MISMATCH');
    // Validate every check even when there is only one snapshot.
    PageCheckDiff::compare($snapshot['report'],$snapshot['report']);
    $latest=[];
    foreach($snapshot['report']['checks'] as $check){$latest[$check['id']]=$check['status'];if(!isset($seen[$check['id']])&&$check['status']==='ISSUE')$seen[$check['id']]=true;}
    if($previous!==null){
     $diff=FixVerification::verify($previous,$snapshot);
     foreach($diff['changes'] as $change){
      $id=$change['finding_id'];
      if($change['outcome']==='VERIFIED_FIXED')$fixed[$id]=true;
      if($change['outcome']==='REGRESSION'&&isset($fixed[$id]))$recurring[$id]=true;
     }
    }
    $previous=$snapshot;
   }
   $open=0;$resolved=0;$recur=0;$new=0;
   foreach($latest as $id=>$status){
    if($status==='ISSUE'){$open++;if(isset($recurring[$id]))$recur++;elseif(!isset($fixed[$id])&&isset($seen[$id]))$new++;}
    elseif(isset($fixed[$id]))$resolved++;
   }
   $missing=count(array_diff(array_keys($seen),array_keys($latest)));
   $totals['analyzed_urls']++;
   if(count($snapshots)>1)$totals['comparable_urls']++;
   $totals['current_open_issues']+=$open;
   $totals['verified_resolved']+=$resolved;
   $totals['recurring_issues']+=$recur;
   $totals['first_seen_in_window']+=$new;
   $totals['not_comparable']+=$missing;
   $pages[$url]=['checks_in_window'=>count($snapshots),'current_open_issues'=>$open,'verified_resolved'=>$resolved,'recurring_issues'=>$recur,'first_seen_in_window'=>$new,'not_comparable'=>$missing];
  }
  ksort($pages,SORT_STRING);
  return ['source'=>'SAVED_LIVE_HTML','summary'=>$totals,'pages'=>$pages,'note'=>'Bounded available history only; no traffic/revenue attribution. Missing checks are never verified fixes. Counts are check-level, not task status.'];
 }
}
