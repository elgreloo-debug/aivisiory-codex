<?php
declare(strict_types=1);
namespace AIVisiory\AI;
final class ServiceReadiness {
 public static function catalog(array $services):array {
  $rows=[];
  foreach($services as $s){
   if(!is_array($s)||!isset($s['id']))throw new \InvalidArgumentException('Invalid service');
   $id=$s['id'];$ai=in_array($id,OfflineAIService::SUPPORTED,true);
   $rows[]=['service_id'=>$id,'declared_status'=>$s['status']??'unknown','ai_related'=>$ai,'offline_preparation'=>$ai?'AVAILABLE':'NOT_APPLICABLE','live_provider'=>'NOT_VERIFIED','billing'=>'DISABLED_UNTIL_VERIFIED','launch_ready'=>false];
  }
  return $rows;
 }
}
