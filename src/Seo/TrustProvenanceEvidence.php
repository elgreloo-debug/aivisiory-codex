<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Page-local provenance declarations, not verification of author identity or source reliability. */
final class TrustProvenanceEvidence {
 public static function inspect(\DOMXPath $xp):array {
  $authorNames=[];
  foreach($xp->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="author"]') as $node){
   $name=trim($node->getAttribute('content'));if($name!==''&&strlen($name)<=200)$authorNames[$name]=true;
  }
  foreach($xp->query('//*[contains(concat(" ",normalize-space(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"))," ")," author ")] | //*[contains(concat(" ",normalize-space(@itemprop)," ")," author ")]') as $node){
   $name=trim($node->getAttribute('content')?:$node->textContent);if($name!==''&&strlen($name)<=200)$authorNames[$name]=true;
  }
  $published=[];$modified=[];
  foreach($xp->query('//meta[@property or @name or @itemprop] | //time[@datetime]') as $node){
   $key=strtolower(trim($node->getAttribute('property')?:($node->getAttribute('name')?:$node->getAttribute('itemprop'))));
   if($node->nodeName==='time')$key=strtolower(trim($node->getAttribute('itemprop')))?:'datepublished';
   $value=trim($node->getAttribute('content')?:$node->getAttribute('datetime'));
   if($value===''||strlen($value)>64)continue;
   if(in_array($key,['article:published_time','datepublished','datecreated'],true))$published[]=$value;
   if(in_array($key,['article:modified_time','datemodified','lastmod'],true))$modified[]=$value;
  }
  $references=0;$external=0;
  foreach($xp->query('//cite | //blockquote[@cite] | //a[@rel]') as $node){
   if($node->nodeName==='cite'||($node->nodeName==='blockquote'&&trim($node->getAttribute('cite'))!=='')){$references++;continue;}
   if(preg_match('/(?:^|\s)(?:citation|external)(?:$|\s)/i',$node->getAttribute('rel')))$external++;
  }
  return ['source'=>'HTML_DECLARATIONS_ONLY','author_declarations'=>count($authorNames),'publication_date_declarations'=>array_slice($published,0,20),'modification_date_declarations'=>array_slice($modified,0,20),'citation_markup_count'=>$references,'explicit_reference_links'=>$external,'limitation'=>'Dates and authors are unverified declarations. Citation markup does not establish reliable sources, accuracy, freshness or AI citations.'];
 }
}
