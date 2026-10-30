<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
require_once __DIR__.'/../Seo/ActionProgress.php';
use AIVisiory\Seo\ActionProgress;
/** Read-only presentation adapter for the existing stored SEO report/action-progress contract.
 * Does not create a second task store or permit self-verification of fixes.
 */
final class StoredReportActionBridge {
 public static function build(array $report,array $saved=[]):array {
  if(($report['source']??null)!=='LIVE_HTML')throw new \InvalidArgumentException('Only stored LIVE_HTML reports are supported');
  $report=ActionProgress::apply($report,$saved);
  $counts=['critical'=>0,'high'=>0,'medium'=>0,'low'=>0];$tasks=[];
  foreach($report['action_plan'] as $step){
   $priority=$step['priority']??null;
   if(!is_string($priority)||!array_key_exists($priority,$counts))throw new \InvalidArgumentException('Invalid priority');
   $status=$step['status']??'NOT_STARTED';
   if(!in_array($status,ActionProgress::STATUSES,true))throw new \InvalidArgumentException('Invalid task status');
   $counts[$priority]++;
   $tasks[]=['finding_id'=>$step['finding_id'],'priority'=>$priority,'action'=>$step['action'],
    'evidence'=>$step['evidence'],'verification'=>$step['verification'],'status'=>$status,
    'fingerprint'=>$step['fingerprint'],'status_updated_at'=>$step['status_updated_at']??null];
  }
  $order=['critical'=>0,'high'=>1,'medium'=>2,'low'=>3];
  usort($tasks,static fn(array $a,array $b):int=>($order[$a['priority']]<=>$order[$b['priority']])?:strcmp($a['finding_id'],$b['finding_id']));
  $next=null;
  foreach($tasks as $task){if(!in_array($task['status'],['DONE','DISMISSED'],true)){$next=$task;break;}}
  return ['schema'=>'stored_report_action_view_v1','source'=>'LIVE_HTML','tasks'=>$tasks,'priorities'=>$counts,
   'completion'=>$report['completion'],'next_action'=>$next,
   'limitations'=>['Task state comes from the existing tenant-scoped ActionProgressRepository.','DONE is a user progress state, not independent verification of an SEO fix.']];
 }
}
