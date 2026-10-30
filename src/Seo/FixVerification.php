<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageCheckDiff.php';
/** Independent evidence from two persisted, URL-scoped LIVE_HTML snapshots. */
final class FixVerification {
 public static function verify(array $before,array $after):array {
  foreach([$before,$after] as $snapshot){
   if(!is_int($snapshot['id']??null)||$snapshot['id']<1||!is_string($snapshot['checked_at']??null)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$snapshot['checked_at'])||!is_array($snapshot['report']??null))throw new \InvalidArgumentException('INVALID_SNAPSHOT');
  }
  // Prevent false verification across distinct URLs or malformed persisted timestamps.
  foreach([$before,$after] as $snapshot){
   $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$snapshot['checked_at'],new \DateTimeZone('UTC'));
   if(!$date||$date->format('Y-m-d H:i:s')!==$snapshot['checked_at'])throw new \InvalidArgumentException('INVALID_TIMESTAMP');
  }
  $oldUrl=$before['report']['url']??null;$newUrl=$after['report']['url']??null;
  if($oldUrl!==null||$newUrl!==null){
   if(!is_string($oldUrl)||!is_string($newUrl)||$oldUrl===''||$oldUrl!==$newUrl)throw new \InvalidArgumentException('REPORT_URL_MISMATCH');
  }
  if($before['id'] >= $after['id']||$before['checked_at']>$after['checked_at'])throw new \InvalidArgumentException('INVALID_ORDER');
  $diff=PageCheckDiff::compare($before['report'],$after['report']);
  $verified=[];$unresolved=[];
  foreach($diff['fixed'] as $entry)$verified[]=['finding_id'=>$entry['id'],'status'=>'VERIFIED_FIXED','verified_at'=>$after['checked_at'],'before_check_id'=>$before['id'],'after_check_id'=>$after['id']];
  foreach($diff['remaining'] as $entry)$unresolved[]=['finding_id'=>$entry['id'],'status'=>'STILL_PRESENT'];
  foreach($diff['removed_checks'] as $entry)if($entry['status']==='ISSUE')$unresolved[]=['finding_id'=>$entry['id'],'status'=>'NOT_RECHECKED'];
  // Newly introduced checks with ISSUE are genuine new issues, not merely changed existing checks.
  $newIssues=array_column($diff['new_issues'],'id');
  foreach($diff['added_checks'] as $entry)if($entry['status']==='ISSUE')$newIssues[]=$entry['id'];
  // Per-check transitions preserve evidence without treating removed checks as fixed.
  $changes=[];
  foreach(['fixed'=>'VERIFIED_FIXED','new_issues'=>'REGRESSION','remaining'=>'STILL_PRESENT','still_passed'=>'STILL_PASSED'] as $group=>$state){
   foreach($diff[$group] as $entry)$changes[]=['finding_id'=>$entry['id'],'outcome'=>$state,'before_status'=>$entry['before']['status'],'after_status'=>$entry['after']['status'],'before_evidence'=>$entry['before']['evidence'],'after_evidence'=>$entry['after']['evidence']];
  }
  foreach($diff['added_checks'] as $entry)$changes[]=['finding_id'=>$entry['id'],'outcome'=>'NEW_CHECK','before_status'=>null,'after_status'=>$entry['status'],'before_evidence'=>null,'after_evidence'=>$entry['evidence']];
  foreach($diff['removed_checks'] as $entry)$changes[]=['finding_id'=>$entry['id'],'outcome'=>'NOT_RECHECKED','before_status'=>$entry['status'],'after_status'=>null,'before_evidence'=>$entry['evidence'],'after_evidence'=>null];
  return ['source'=>'LIVE_HTML_RECHECK','baseline_id'=>$before['id'],'recheck_id'=>$after['id'],'baseline_at'=>$before['checked_at'],'rechecked_at'=>$after['checked_at'],'verified'=>$verified,'unresolved'=>$unresolved,'new_issues'=>$newIssues,'changes'=>$changes,'summary'=>['verified'=>count($verified),'unresolved'=>count($unresolved),'new_issues'=>count($newIssues)],'note'=>'Verification confirms a check changed from ISSUE to PASS in two stored snapshots; it does not prove business uplift or identify the exact edit time.'];
 }
}
