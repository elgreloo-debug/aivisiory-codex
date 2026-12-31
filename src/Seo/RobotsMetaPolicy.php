<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Parse HTML robots directives without implying that a crawler will obey them. */
final class RobotsMetaPolicy {
 /** Read all matching robots meta tags, including duplicates and mixed-case names. */
 public static function fromDom(\DOMXPath $xpath,string $agent='googlebot'):array {
  $meta=[];
  foreach($xpath->query('//meta[@name]') as $node){
   $name=strtolower(trim($node->getAttribute('name')));
   if(!in_array($name,['robots',strtolower(trim($agent))],true))continue;
   $value=trim($node->getAttribute('content'));
   if($value==='')continue;
   $meta[$name]=isset($meta[$name])?$meta[$name].', '.$value:$value;
  }
  return $meta;
 }
 public static function inspect(array $meta,string $agent='googlebot'):array {
  $directives=[];$noindex=false;$nofollow=false;
  foreach($meta as $name=>$value){
   if(!is_string($name)||!in_array(strtolower(trim($name)),['robots',strtolower(trim($agent))],true)||!is_string($value))continue;
   foreach(explode(',',strtolower($value)) as $chunk){
    $chunk=trim($chunk);
    if($chunk==='')continue;
    // Directives are comma-delimited; tolerate whitespace between simple tokens.
    foreach(preg_split('/\s+/', $chunk)?:[] as $token){
     if(!in_array($token,['noindex','nofollow','none','index','follow','all'],true))continue;
     $directives[$token]=true;
     if($token==='noindex'||$token==='none')$noindex=true;
     if($token==='nofollow'||$token==='none')$nofollow=true;
    }
   }
  }
  return ['noindex'=>$noindex,'nofollow'=>$nofollow,'directives'=>array_keys($directives)];
 }
}
