<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/FixVerification.php';
/** Deterministic history of findings across ordered, persisted HTML checks. No API calls. */
final class RecommendationTimeline {
 public static function build(array $snapshots):array {
  if(count($snapshots)<2 || count($snapshots)>100)throw new \InvalidArgumentException('INVALID_HISTORY_SIZE');
  $timeline=[];$transitions=[];$previous=null;
  foreach($snapshots as $snapshot){
   if(!is_array($snapshot)||!is_int($snapshot['id']??null)||($snapshot['id']??0)<1||!is_string($snapshot['checked_at']??null)||!is_array($snapshot['report']??null))throw new \InvalidArgumentException('INVALID_SNAPSHOT');
   // Delegate URL, timestamp, ordering, and check validation to the existing canonical verifier.
   if($previous!==null){
    $comparison=FixVerification::verify($previous,$snapshot);
    foreach($comparison['changes'] as $change){
     $id=$change['finding_id'];$outcome=$change['outcome'];
     $transition=['finding_id'=>$id,'outcome'=>$outcome,'before_check_id'=>$previous['id'],'after_check_id'=>$snapshot['id'],'checked_at'=>$snapshot['checked_at'],'before_status'=>$change['before_status'],'after_status'=>$change['after_status']];
     $timeline[$id][]=$transition;$transitions[]=$transition;
    }
   }
   $previous=$snapshot;
  }
  ksort($timeline,SORT_STRING);
  $latest=[];
  foreach($timeline as $id=>$history){
   $last=$history[count($history)-1];
   $latest[$id]=['finding_id'=>$id,'outcome'=>$last['outcome'],'latest_status'=>$last['after_status'],'last_checked_at'=>$last['checked_at'],'transition_count'=>count($history),'reappeared'=>self::reappeared($history)];
  }
  return ['source'=>'LIVE_HTML_HISTORY','first_check_id'=>$snapshots[0]['id'],'last_check_id'=>$previous['id'],'transitions'=>$transitions,'by_finding'=>$timeline,'latest'=>$latest,'note'=>'Only comparable checks are matched by stable finding ID. Missing checks are not verified fixes. User task status remains independent.'];
 }
 private static function reappeared(array $history):bool {
  $hadFix=false;
  foreach($history as $event){
   if($event['outcome']==='VERIFIED_FIXED')$hadFix=true;
   if($hadFix && $event['outcome']==='REGRESSION')return true;
  }
  return false;
 }
}
