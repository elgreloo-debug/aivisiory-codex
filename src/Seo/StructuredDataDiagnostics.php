<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Offline JSON-LD structural diagnostics; never claims Google rich-result eligibility. */
final class StructuredDataDiagnostics {
 public static function inspect(array $blocks):array {
  if(count($blocks)>100)throw new \InvalidArgumentException('TOO_MANY_JSONLD_BLOCKS');
  $out=['blocks'=>count($blocks),'valid_json'=>0,'invalid_json'=>0,'types'=>[],'issues'=>[],'entities'=>0,
   'entity_counts_by_type'=>[],'property_presence_by_type'=>[],'status'=>'LOCAL_JSONLD_STRUCTURE_ONLY'];
  foreach($blocks as $i=>$raw){
   if(!is_string($raw)||strlen($raw)>262144)throw new \InvalidArgumentException('JSONLD_BLOCK_TOO_LARGE');
   try{$value=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){$out['invalid_json']++;$out['issues'][]=['block'=>$i,'code'=>'INVALID_JSON'];continue;}
   if(!is_array($value)){$out['invalid_json']++;$out['issues'][]=['block'=>$i,'code'=>'NON_OBJECT_JSONLD'];continue;}
   $out['valid_json']++;
   self::walk($value,$i,$out,0);
  }
  $out['types']=array_values(array_unique($out['types']));sort($out['types']);
  return $out;
 }
 private static function walk(array $node,int $block,array &$out,int $depth):void {
  if($depth>20){$out['issues'][]=['block'=>$block,'code'=>'MAX_DEPTH'];return;}
  if(array_is_list($node)){foreach($node as $child)if(is_array($child))self::walk($child,$block,$out,$depth+1);return;}
  if(isset($node['@graph'])&&is_array($node['@graph']))self::walk($node['@graph'],$block,$out,$depth+1);
  if(array_key_exists('@type',$node)){
   $out['entities']++;
   $types=is_array($node['@type'])?$node['@type']:[$node['@type']];
   $seenTypes=[];
   foreach($types as $type){
    if(!is_string($type)||trim($type)===''||strlen($type)>160){$out['issues'][]=['block'=>$block,'code'=>'INVALID_TYPE'];continue;}
    $out['types'][]=$type;$name=self::typeName($type);
    if($name===''||isset($seenTypes[$name]))continue;
    $seenTypes[$name]=true;
    $out['entity_counts_by_type'][$name]=($out['entity_counts_by_type'][$name]??0)+1;
    foreach(self::declaredProperties($name) as $property){
     if(!array_key_exists($property,$node)||!self::hasDeclaredValue($node[$property]))continue;
     $out['property_presence_by_type'][$name][$property]=($out['property_presence_by_type'][$name][$property]??0)+1;
    }
   }
   if(!isset($node['@context'])&&$depth===0)$out['issues'][]=['block'=>$block,'code'=>'CONTEXT_MISSING'];
  }elseif($depth===0&&!isset($node['@graph']))$out['issues'][]=['block'=>$block,'code'=>'TYPE_MISSING'];
  if(isset($node['@id'])&&(!is_string($node['@id'])||trim($node['@id'])===''))$out['issues'][]=['block'=>$block,'code'=>'INVALID_ID'];
  // Embedded entities may be nested in properties, not only @graph.
  foreach($node as $key=>$value){if($key==='@graph'||$key==='@context'||$key==='@type')continue;
   if(is_array($value)){
    if(array_is_list($value)){foreach($value as $child)if(is_array($child))self::walk($child,$block,$out,$depth+1);}
    elseif(isset($value['@type'])||isset($value['@graph']))self::walk($value,$block,$out,$depth+1);
   }
  }
 }
 private static function typeName(string $type):string {
  $type=trim($type);
  return preg_replace('~^https?://schema\\.org/~i','',$type)??$type;
 }
 /** Whitelisted fields make the output a bounded presence summary, never a copy of page data. */
 private static function declaredProperties(string $type):array {
  return match($type){
   'Product'=>['name','description','image','sku','gtin','gtin8','gtin12','gtin13','gtin14','offers','brand','category','additionalProperty','aggregateRating','review','isAccessoryOrSparePartFor','isConsumableFor','isVariantOf','hasVariant','warranty'],
   'ProductGroup'=>['name','description','productGroupID','hasVariant','variesBy'],
   'Offer'=>['price','priceCurrency','availability','url','seller','itemCondition','hasMerchantReturnPolicy','warranty'],
   'AggregateRating'=>['ratingValue','reviewCount','ratingCount','bestRating','worstRating'],
   'Organization','Corporation'=>['name','url','logo','address','contactPoint','sameAs'],
   'LocalBusiness'=>['name','url','image','address','telephone','openingHours','openingHoursSpecification','priceRange','areaServed','sameAs','additionalType'],
   'Article','BlogPosting'=>['headline','description','author','datePublished','dateModified','publisher','citation','isBasedOn'],
   'VideoObject'=>['name','description','thumbnailUrl','uploadDate','duration','contentUrl','embedUrl'],
   'Event'=>['name','startDate','endDate','location','offers','organizer'],
   'Recipe'=>['name','description','recipeIngredient','recipeInstructions','image','author'],
   'JobPosting'=>['title','description','datePosted','validThrough','hiringOrganization','jobLocation','baseSalary'],
   'SoftwareApplication'=>['name','description','applicationCategory','operatingSystem','offers','aggregateRating'],
   'BreadcrumbList'=>['itemListElement'],
   'FAQPage'=>['mainEntity'],
   default=>[]
  };
 }
 private static function hasDeclaredValue(mixed $value):bool {
  if($value===null)return false;
  if(is_string($value))return trim($value)!=='';
  if(is_array($value))return $value!==[];
  return true;
 }
}
