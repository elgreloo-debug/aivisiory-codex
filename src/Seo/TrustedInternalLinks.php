<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Crawl\UrlReference;
require_once __DIR__.'/../Crawl/UrlReference.php';

/** Extract absolute same-origin HTTP(S) destinations from the fetched HTML only. */
final class TrustedInternalLinks {
 public static function extract(string $html,string $url,?string $effectiveUrl=null):array {
  if(!class_exists('DOMDocument'))throw new \RuntimeException('DOM_EXTENSION_REQUIRED');
  // The selected project URL owns this snapshot. Redirects only change the document base.
  $origin=UrlReference::origin($url);
  $document=UrlReference::absolute($effectiveUrl??$url);
  if(UrlReference::origin($document)!==$origin)throw new \InvalidArgumentException('CROSS_ORIGIN_CAPTURE');
  $doc=new \DOMDocument();$old=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  $xp=new \DOMXPath($doc);$out=[];
  $base=$document;
  $ref=trim($xp->evaluate('string((//base[@href and not(ancestor::template or ancestor::noscript)])[1]/@href)'));
  if($ref!==''){
   try{$base=UrlReference::resolve($document,$ref);}
   catch(\InvalidArgumentException){$base=null;} // Only explicit absolute URLs are safe to classify.
  }
  foreach($xp->query('//a[@href and not(ancestor::template or ancestor::noscript)]') as $node){
   $href=trim($node->getAttribute('href'));
   if($href==='')continue;
   try{
    $target=$base===null?UrlReference::absolute($href):UrlReference::resolve($base,$href);
    if(UrlReference::origin($target)!==$origin)continue;
   }catch(\InvalidArgumentException){continue;}
   // Fragments identify positions within a document, not additional graph nodes.
   if($target===$document&&str_contains($href,'#'))continue;
   $out[$target]=true;
   if(count($out)>20000)throw new \InvalidArgumentException('TOO_MANY_LINK_TARGETS');
  }
  return array_keys($out);
 }
}
