<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
/** Strict, deterministic action summary for local page bundle, without persistence or billing. */
final class LocalActionView {
 public static function build(array $recommendations):array {
  $counts=['P0'=>0,'P1'=>0,'P2'=>0];$seen=[];$tasks=[];
  foreach($recommendations as $rec){
   if(!is_array($rec))throw new \InvalidArgumentException('Invalid recommendation');
   $priority=$rec['priority']??null;
   if(!is_string($priority)||!array_key_exists($priority,$counts))throw new \InvalidArgumentException('Invalid priority');
   $code=$rec['finding_code']??$rec['check_id']??$rec['evidence']['rule']??$rec['code']??null;
   $action=$rec['action_code']??$rec['recommended_fix']??$rec['action']??null;
   if(!is_string($code)||trim($code)===''||!is_string($action)||trim($action)==='')throw new \InvalidArgumentException('Missing action identity');
   $key=$code.'|'.$action;
   if(isset($seen[$key]))continue;
   $seen[$key]=true;$counts[$priority]++;
   $tasks[]=['finding_code'=>$code,'action_code'=>$action,'priority'=>$priority,'evidence'=>$rec['evidence']??null,'status'=>'OPEN'];
  }
  usort($tasks,static fn(array $a,array $b):int=>strcmp($a['priority'],$b['priority'])?:strcmp($a['finding_code'],$b['finding_code'])?:strcmp($a['action_code'],$b['action_code']));
  return ['schema'=>'local_action_view_v1','total'=>count($tasks),'priorities'=>$counts,'next_action'=>$tasks[0]??null,'tasks'=>$tasks,'status'=>'UNSAVED_PREVIEW','limitations'=>['Actions are derived from supplied HTML and are not persisted or independently verified.']];
 }
}
