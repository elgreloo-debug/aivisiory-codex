<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
require_once __DIR__.'/HtmlRecommendationBridge.php';
require_once __DIR__.'/LocalActionView.php';
require_once __DIR__.'/ScopedActionWorkspace.php';
/** Offline adapter: observed HTML -> evidence-backed actions -> tenant-scoped progress. */
final class HtmlActionWorkspaceBridge {
 public static function build(array $signals,int $tenantId,int $projectId,int $pageId,string $url,string $observedAt,?array $workspace=null):array {
  if($tenantId<1)throw new \InvalidArgumentException('Invalid tenant');
  $recommendations=HtmlRecommendationBridge::fromSignals($signals,$projectId,$pageId,$observedAt);
  $severity=['critical'=>'P0','high'=>'P1','medium'=>'P2','low'=>'P2'];
  $actions=[];
  foreach($recommendations as $rec){
   $actions[]=['priority'=>$severity[$rec['severity']],'finding_code'=>$rec['check_id'],'action_code'=>$rec['action'],'evidence'=>$rec['evidence']];
  }
  $view=LocalActionView::build($actions);
  $workspace ??= ScopedActionWorkspace::initialize($tenantId,$projectId,$url);
  $view=ScopedActionWorkspace::overlay($workspace,$view,$tenantId,$projectId,$url);
  $metadata=[];
  foreach($recommendations as $rec){$metadata[$rec['check_id']]=['title'=>$rec['title'],'problem'=>$rec['problem'],'action'=>$rec['action'],'verification'=>$rec['verification'],'severity'=>$rec['severity'],'evidence'=>$rec['evidence']];}
  foreach($view['tasks'] as &$task){$task['details']=$metadata[$task['finding_code']];}unset($task);
  return ['schema'=>'html_action_workspace_v1','project_id'=>$projectId,'page_id'=>$pageId,'url'=>$url,'observed_at'=>$observedAt,'workspace_revision'=>$workspace['revision'],'workspace'=>$workspace,'view'=>$view,'source'=>'HTML_ONLY','limitations'=>['Offline preview; persistence and authorization must be enforced by the caller.','HTML evidence does not prove changes in rankings, traffic, or revenue.']];
 }
}
