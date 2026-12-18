<?php
declare(strict_types=1);
namespace AIVisiory\Crawl;
require_once __DIR__.'/UrlReference.php';
/** XML inspection only; no external entities, remote includes or index recursion. */
final class SitemapPolicy {
 public static function inspect(string $xml,string $pageUrl):array {
  $pageUrl=UrlReference::absolute($pageUrl);
  if(strlen($xml)>1048576||!preg_match('//u',$xml)||str_contains($xml,"\0")||preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i',$xml))throw new \InvalidArgumentException('UNSAFE_OR_LARGE_SITEMAP');
  $base=['status'=>'INVALID','kind'=>null,'entries'=>0,'invalid_entries'=>0,'duplicates'=>0,'foreign_hosts'=>0,'listed'=>null,'child_sitemaps'=>0,'invalid_lastmod'=>0,'scope'=>'single_provided_XML_no_index_recursion_or_index_coverage'];
  if(trim($xml)==='')return $base;
  $doc=new \DOMDocument();$doc->resolveExternals=false;$doc->substituteEntities=false;$old=libxml_use_internal_errors(true);
  try{$ok=$doc->loadXML($xml,LIBXML_NONET|LIBXML_NOBLANKS|LIBXML_COMPACT);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  if(!$ok||!$doc->documentElement)return $base;
  $root=$doc->documentElement;if(!in_array($root->localName,['urlset','sitemapindex'],true)||$root->namespaceURI!=='http://www.sitemaps.org/schemas/sitemap/0.9')return $base;
  $xp=new \DOMXPath($doc);$xp->registerNamespace('sm','http://www.sitemaps.org/schemas/sitemap/0.9');$kind=$root->localName;$nodes=$xp->query($kind==='urlset'?'/sm:urlset/sm:url':'/sm:sitemapindex/sm:sitemap');
  if(!$nodes->length||$nodes->length!==$xp->query('/*/*')->length)return $base;
  if($nodes->length>5000)throw new \InvalidArgumentException('SITEMAP_ENTRY_LIMIT');
  $out=$base;$out['status']='PARSED';$out['kind']=$kind;$out['listed']=$kind==='urlset'?false:null;$seen=[];$host=strtolower((string)parse_url($pageUrl,PHP_URL_HOST));
  foreach($nodes as $n){$out['entries']++;$locs=$xp->query('./sm:loc',$n);if($locs->length!==1){$out['invalid_entries']++;continue;}
   $loc=trim($locs->item(0)->textContent);
   try{$parsed=parse_url($loc);if(isset($parsed['fragment']))throw new \InvalidArgumentException('FRAGMENT');$loc=UrlReference::absolute($loc);}catch(\InvalidArgumentException $e){$out['invalid_entries']++;continue;}
   if(isset($seen[$loc]))$out['duplicates']++;$seen[$loc]=true;
   if(strtolower((string)parse_url($loc,PHP_URL_HOST))!==$host)$out['foreign_hosts']++;
   if($kind==='urlset'&&$loc===$pageUrl)$out['listed']=true;
   if($kind==='sitemapindex')$out['child_sitemaps']++;
   $dates=$xp->query('./sm:lastmod',$n);if($dates->length>1)$out['invalid_lastmod']++;
   if($dates->length){$date=trim($dates->item(0)->textContent);$valid=false;
    if(preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)){$dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);$valid=$dt&&$dt->format('Y-m-d')===$date;}
    elseif(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D',$date)){try{$dt=new \DateTimeImmutable($date);$errors=\DateTimeImmutable::getLastErrors();$valid=$errors===false||(!$errors['warning_count']&&!$errors['error_count']);}catch(\Exception $e){}}
    if(!$valid)$out['invalid_lastmod']++;
   }
  }
  return $out;
 }
}
