<?php
declare(strict_types=1);
namespace AIVisiory\Audit;
/** Local advisory JSON-LD profiles. Not a Google eligibility validator or remote schema resolver. */
final class SchemaAudit {
 public const PROFILES=[
  'Organization'=>['name','url'],'LocalBusiness'=>['name','address'],'Product'=>['name','image'],'Offer'=>['price','priceCurrency'],
  'AggregateRating'=>['ratingValue','ratingCount'],'BreadcrumbList'=>['itemListElement'],'Article'=>['headline','author','datePublished'],
  'BlogPosting'=>['headline','author','datePublished'],'VideoObject'=>['name','description','thumbnailUrl','uploadDate'],'Recipe'=>['name','recipeIngredient','recipeInstructions'],
  'Event'=>['name','startDate','location'],'JobPosting'=>['title','description','datePosted','hiringOrganization'],'SoftwareApplication'=>['name','applicationCategory','operatingSystem'],
  'FAQPage'=>['mainEntity']
 ];
 public static function run(\DOMXPath $xp):array {
  $invalid=0;$blocks=0;$nodes=[];$tooDeep=false;
  $visit=static function(mixed $v,int $depth)use(&$visit,&$nodes,&$tooDeep):void {
   if(!is_array($v))return;if($depth>20||count($nodes)>=1000){$tooDeep=true;return;}
   if(isset($v['@type']))$nodes[]=$v;
   foreach($v as $key=>$child)if(is_array($child))$visit($child,$depth+1);
  };
  foreach($xp->query('//script[@type]') as $n){if(!preg_match('~^application/ld\+json(?:\s*;|\s*$)~i',trim($n->getAttribute('type'))))continue;$blocks++;if($blocks>100){$tooDeep=true;break;}
   try{$data=json_decode($n->textContent,true,32,JSON_THROW_ON_ERROR);if(!is_array($data)||$data===[])$invalid++;else $visit($data,0);}catch(\JsonException $e){$invalid++;}
  }
  $types=[];$profiles=[];$invalidValues=0;
  foreach($nodes as $node){
   $ts=$node['@type'];if(is_string($ts))$ts=[$ts];if(!is_array($ts)||!array_is_list($ts)){$invalidValues++;continue;}
   foreach($ts as $type){if(!is_string($type)||!preg_match('~^(?:(?:https?://schema\.org)/)?([A-Za-z][A-Za-z0-9]{0,119})$~D',$type,$m)){$invalidValues++;continue;}$type=$m[1];$types[$type]=true;
    if(!isset(self::PROFILES[$type]))continue;$profiles[$type]??=['nodes'=>0,'missing'=>[],'invalid_values'=>0];$profiles[$type]['nodes']++;
    foreach(self::PROFILES[$type] as $property){
     // AggregateRating can express either count; do not require both.
     if($type==='AggregateRating'&&$property==='ratingCount'&&isset($node['reviewCount']))continue;
     if(!isset($node[$property])||$node[$property]===''||$node[$property]===[])$profiles[$type]['missing'][$property]=true;
    }
    foreach(['price','ratingValue','ratingCount','reviewCount'] as $property)if(isset($node[$property])&&(!is_numeric($node[$property])||!is_finite((float)$node[$property])||(float)$node[$property]<0))$profiles[$type]['invalid_values']++;
    if(isset($node['priceCurrency'])&&(!is_string($node['priceCurrency'])||!preg_match('/^[A-Z]{3}$/D',$node['priceCurrency'])))$profiles[$type]['invalid_values']++;
   }
  }
  $checks=[['code'=>'SCHEMA_SYNTAX','factors'=>['A24','L15'],'status'=>!$blocks?'NOT_APPLICABLE':(($invalid||$tooDeep||$invalidValues)?'ISSUE':'PASS'),'evidence'=>['blocks'=>$blocks,'invalid_blocks'=>$invalid,'invalid_type_values'=>$invalidValues,'bounded_limit_reached'=>$tooDeep],'severity'=>'medium','source'=>'USER_SUPPLIED_HTML']];
  $index=0;
  foreach(self::PROFILES as $type=>$props){$index++;$p=$profiles[$type]??['nodes'=>0,'missing'=>[],'invalid_values'=>0];$checks[]=['code'=>'SCHEMA_'.strtoupper($type),'factors'=>['L'.str_pad((string)$index,2,'0',STR_PAD_LEFT)],'status'=>!$p['nodes']?'NOT_APPLICABLE':(($p['missing']||$p['invalid_values'])?'ISSUE':'PASS'),'evidence'=>['type'=>$type,'nodes'=>$p['nodes'],'missing_advisory_fields'=>implode(', ',array_keys($p['missing'])),'invalid_values'=>$p['invalid_values'],'scope'=>'local_advisory_profile_not_google_eligibility'],'severity'=>'medium','source'=>'USER_SUPPLIED_HTML'];}
  return ['checks'=>$checks,'types'=>array_keys($types)];
 }
}
