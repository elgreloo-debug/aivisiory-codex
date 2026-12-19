<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Bounded, page-local JSON-LD entity declaration evidence; no knowledge-graph validation. */
final class EntityEvidence {
 public static function inspect(array $blocks):array {
  if(count($blocks)>100)throw new \InvalidArgumentException('TOO_MANY_JSONLD_BLOCKS');
  $counts=['organizations'=>0,'named_organizations'=>0,'blocks'=>count($blocks),'valid_blocks'=>0,'typed_entities'=>0,'named_entities'=>0,'unnamed_entities'=>0,'entities_with_id'=>0,'publisher_declarations'=>0,'author_declarations'=>0];
  $types=[];$visited=0;
  foreach($blocks as $raw){
   if(!is_string($raw)||strlen($raw)>262144)throw new \InvalidArgumentException('JSONLD_BLOCK_TOO_LARGE');
   $data=json_decode($raw,true,32);
   if(json_last_error()!==JSON_ERROR_NONE||!is_array($data))continue;
   $counts['valid_blocks']++;
   $walk=function($value,int $depth)use(&$walk,&$counts,&$types,&$visited):void{
    if($depth>12||++$visited>5000)return;
    if(!is_array($value))return;
    if(array_is_list($value)){foreach($value as $item)$walk($item,$depth+1);return;}
    $type=$value['@type']??null;
    $declared=is_string($type)?[$type]:(is_array($type)?$type:[]);
    $declared=array_values(array_filter($declared,static fn($t)=>is_string($t)&&trim($t)!==''&&strlen($t)<=100));
    if($declared){
     $counts['typed_entities']++;
     foreach($declared as $t)$types[$t]=true;
     $name=$value['name']??null;
     foreach($declared as $typeName){
      if(!preg_match('~^(?:https?://schema\.org/)?(?:Organization|LocalBusiness|Corporation)$~D',trim($typeName)))continue;
      $counts['organizations']++;
      if(is_string($name)&&preg_match('/[\p{L}\p{N}]/u',$name))$counts['named_organizations']++;
      break;
     }
     if(is_string($name)&&trim($name)!=='')$counts['named_entities']++;else $counts['unnamed_entities']++;
     if(is_string($value['@id']??null)&&trim($value['@id'])!=='')$counts['entities_with_id']++;
    }
    if(array_key_exists('publisher',$value))$counts['publisher_declarations']++;
    if(array_key_exists('author',$value))$counts['author_declarations']++;
    foreach($value as $k=>$child)if(is_array($child)&&$k!=='@context')$walk($child,$depth+1);
   };
   $walk($data,0);
  }
  $names=array_keys($types);sort($names,SORT_STRING);
  return ['source'=>'HTML_JSONLD_ONLY','counts'=>$counts,'declared_types'=>array_slice($names,0,50),'truncated'=>$visited>5000,'limitation'=>'Declared JSON-LD entities only; names are not independently verified, and knowledge-graph recognition or AI visibility is not measured.'];
 }
}
