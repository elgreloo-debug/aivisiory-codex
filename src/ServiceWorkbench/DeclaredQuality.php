<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
final class DeclaredQuality {
 /** Declared quality is evidence supplied by the caller, never verified provenance. */
 public static function assess(array $sources):array {
  $contexts=[];$reasons=[];
  foreach($sources as $source=>$data){
   if(!array_key_exists('_source_context',$data))continue;
   $context=$data['_source_context'];
   if(!is_array($context)||($context!==[]&&array_is_list($context)))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
   foreach(['complete','sampled'] as $key)if(array_key_exists($key,$context)&&!is_bool($context[$key]))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
   $contexts[$source]=array_intersect_key($context,array_flip(['complete','sampled']));
   if(($context['complete']??null)===false)$reasons[]=['source'=>$source,'code'=>'DECLARED_INCOMPLETE'];
   if(($context['sampled']??null)===true)$reasons[]=['source'=>$source,'code'=>'DECLARED_SAMPLED'];
  }
  return ['declared_contexts'=>$contexts,'independently_verified'=>false,'recommendations_suppressed'=>$reasons!==[],'reasons'=>$reasons];
 }
}
