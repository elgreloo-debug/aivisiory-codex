<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Page-local provenance declarations, not verification of author identity or source reliability. */
require_once __DIR__.'/../Crawl/UrlReference.php';
final class TrustProvenanceEvidence {
 public static function inspect(\DOMXPath $xp,?string $base=null):array {
  $authorNames=[];
  foreach($xp->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="author"]') as $node){
   $name=trim($node->getAttribute('content'));if($name!==''&&strlen($name)<=200)$authorNames[$name]=true;
  }
  foreach($xp->query('//*[contains(concat(" ",normalize-space(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"))," ")," author ")] | //*[contains(concat(" ",normalize-space(@itemprop)," ")," author ")]') as $node){
   $name=trim($node->getAttribute('content')?:$node->textContent);if($name!==''&&strlen($name)<=200)$authorNames[$name]=true;
  }
  $published=[];$modified=[];$overflow=false;
  foreach($xp->query('//meta[@property or @name or @itemprop] | //time[@datetime and @itemprop]') as $node){
   if($xp->evaluate('boolean(ancestor::template|ancestor::noscript|ancestor::svg)',$node))continue;
   $key=strtolower(trim($node->getAttribute('property')?:($node->getAttribute('name')?:$node->getAttribute('itemprop'))));
   if($node->nodeName==='time')$key=strtolower(trim($node->getAttribute('itemprop')));
   $value=trim($node->getAttribute('content')?:$node->getAttribute('datetime'));
   if(strlen($value)>64)$value='';
   if(in_array($key,['article:published_time','datepublished'],true)){
    if(count($published)<20)$published[]=$value;else $overflow=true;
   }
   if(in_array($key,['article:modified_time','datemodified','lastmod','og:updated_time','dcterms.modified'],true)){
    if(count($modified)<20)$modified[]=$value;else $overflow=true;
   }
  }
  $references=$external=$invalid=0;
  foreach($xp->query('//cite | //blockquote[@cite] | //q[@cite] | //a[@rel]') as $node){
   if($xp->evaluate('boolean(ancestor::template|ancestor::noscript)',$node))continue;
   if($node->nodeName==='a'){
    if(!preg_match('/(?:^|\s)(?:cite|citation)(?:$|\s)/i',$node->getAttribute('rel')))continue;
    $external++;$href=trim($node->getAttribute('href'));
   }else{
    $references++;
    if($node->nodeName==='cite'){
     if(trim($node->textContent)==='')$invalid++;
     continue;
    }
    $href=trim($node->getAttribute('cite'));
   }
   if($href===''||$href[0]==='#'){$invalid++;continue;}
   try{
    if($base!==null)\AIVisiory\Crawl\UrlReference::resolve($base,$href);
    else \AIVisiory\Crawl\UrlReference::absolute($href);
   }catch(\InvalidArgumentException){$invalid++;}
  }
  return ['date_overflow'=>$overflow,'invalid_citations'=>$invalid,'source'=>'HTML_DECLARATIONS_ONLY','author_declarations'=>count($authorNames),'publication_date_declarations'=>array_slice($published,0,20),'modification_date_declarations'=>array_slice($modified,0,20),'citation_markup_count'=>$references,'explicit_reference_links'=>$external,'limitation'=>'Dates and authors are unverified declarations. Citation markup does not establish reliable sources, accuracy, freshness or AI citations.'];
 }
}
