<?php
declare(strict_types=1);
namespace AIVisiory\Growth;
/** Select only a freshly server-derived GSC action, never browser-provided evidence. */
final class TrustedActionSelection {
 public static function select(array $plan,string $key):array {
  if(!preg_match('/^[a-f0-9]{20}$/D',$key))throw new \InvalidArgumentException('INVALID_ACTION_KEY');
  foreach($plan as $action){
   if(!is_array($action)||!is_string($action['id']??null))continue;
   if(hash_equals($action['id'],$key))return $action;
  }
  throw new \InvalidArgumentException('ACTION_NOT_IN_CURRENT_GSC_PLAN');
 }
}
