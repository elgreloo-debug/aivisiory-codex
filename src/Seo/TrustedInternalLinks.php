<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Crawl\UrlReference;
require_once __DIR__.'/DocumentLinks.php';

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
  $resolver=new DocumentLinks($document,$xp);
  foreach($xp->query('//a[@href and not(ancestor::template or ancestor::noscript)]') as $node){
   [$kind,$target]=$resolver->classify($node->getAttribute('href'));
   if($kind!=='internal')continue;
   $out[$target]=true;
   if(count($out)>20000)throw new \InvalidArgumentException('TOO_MANY_LINK_TARGETS');
  }
  return array_keys($out);
 }
}
