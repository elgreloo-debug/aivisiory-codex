<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
require_once __DIR__.'/RecommendationEngine.php';
/** Presentation contract for a single-page findings + recommendations view. */
final class UnifiedRecommendationView {
 public static function build(array $recommendations):array {
  $allowed=['OPEN','IN_PROGRESS','USER_MARKED_FIXED','VERIFIED_FIXED','STILL_PRESENT','NOT_APPLICABLE'];
  $byId=[];
  foreach($recommendations as $candidate){
   if(!is_array($candidate)||!is_string($candidate['id']??null)||$candidate['id']===''||!in_array($candidate['status']??null,$allowed,true))throw new \InvalidArgumentException('Invalid recommendation');
   foreach(['severity','title','problem','action','verification','evidence'] as $key)if(!array_key_exists($key,$candidate))throw new \InvalidArgumentException('Missing '.$key);
   if(!in_array($candidate['severity'],['critical','high','medium','low'],true)||!is_array($candidate['evidence'])||!$candidate['evidence'])throw new \InvalidArgumentException('Invalid recommendation evidence');
   if(isset($byId[$candidate['id']]))throw new \InvalidArgumentException('Duplicate recommendation id');
   $byId[$candidate['id']]=$candidate;
  }
  $ordered=RecommendationEngine::prioritize(array_values($byId));
  $counts=['critical'=>0,'high'=>0,'medium'=>0,'low'=>0];$statusCounts=array_fill_keys($allowed,0);$tasks=[];
  foreach($ordered as $item){
   $counts[$item['severity']]++;$statusCounts[$item['status']]++;
   $tasks[]=['id'=>$item['id'],'priority'=>$item['severity'],'title'=>$item['title'],'problem'=>$item['problem'],'action'=>$item['action'],'verification'=>$item['verification'],'status'=>$item['status'],'evidence'=>$item['evidence'],'expected_effect'=>$item['expected_effect']??null];
  }
  $pending=array_values(array_filter($tasks,static fn($t)=>!in_array($t['status'],['VERIFIED_FIXED','NOT_APPLICABLE'],true)));
  return ['schema'=>'unified_recommendations_v1','total'=>count($tasks),'priorities'=>$counts,'statuses'=>$statusCounts,'pending'=>count($pending),'next_action'=>$pending[0]??null,'tasks'=>$tasks,'limitations'=>['Findings depend on supplied observations. Predicted SEO traffic or ranking impact is not verified.']];
 }
}
