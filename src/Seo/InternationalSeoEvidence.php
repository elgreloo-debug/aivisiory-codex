<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Bounded static declaration diagnostics; does not fetch URLs or verify reciprocal hreflang. */
final class InternationalSeoEvidence {
 public static function inspect(string $pageUrl,array $canonical,array $alternates):array {
  if(count($canonical)>100||count($alternates)>500)throw new \InvalidArgumentException('DECLARATION_LIMIT');
  $base=parse_url($pageUrl);
  if(!is_array($base)||!isset($base['scheme'],$base['host'])||!in_array(strtolower($base['scheme']),['http','https'],true)||(isset($base['user'])||isset($base['pass'])))throw new \InvalidArgumentException('INVALID_PAGE_URL');
  $errors=[];$canonicalUrls=[];
  foreach($canonical as $href){
   if(!is_string($href)||strlen($href)>2048){$errors[]='INVALID_CANONICAL';continue;}
   $url=self::normalize($href,$base);
   if($url===null)$errors[]='INVALID_CANONICAL';else $canonicalUrls[]=$url;
  }
  if(count($canonical)!==1)$errors[]='CANONICAL_COUNT';
  if(count(array_unique($canonicalUrls))!==count($canonicalUrls))$errors[]='DUPLICATE_CANONICAL';
  $langs=[];$valid=0;$xDefault=0;
  foreach($alternates as $entry){
   if(!is_array($entry)||!is_string($entry['lang']??null)||!is_string($entry['href']??null)){$errors[]='INVALID_HREFLANG_ENTRY';continue;}
   $lang=strtolower(trim($entry['lang']));
   if(!preg_match('/^(?:[a-z]{2,3}(?:-[a-z0-9]{2,8})*|x-default)$/D',$lang)){$errors[]='INVALID_LANGUAGE_TAG';continue;}
   if(self::normalize($entry['href'],$base)===null){$errors[]='INVALID_HREFLANG_URL';continue;}
   if(isset($langs[$lang]))$errors[]='DUPLICATE_HREFLANG_LANGUAGE';
   $langs[$lang]=true;$valid++;if($lang==='x-default')$xDefault++;
  }
  return ['canonical_count'=>count($canonical),'canonical_resolved'=>$canonicalUrls,
   'hreflang_count'=>count($alternates),'valid_hreflang_count'=>$valid,
   'languages'=>array_keys($langs),'x_default_count'=>$xDefault,
   'issues'=>array_values(array_unique($errors)),
   'status'=>'HTML_DECLARATIONS_ONLY_TARGETS_AND_RECIPROCALS_NOT_VERIFIED'];
 }
 private static function normalize(string $href,array $base):?string {
  $href=trim($href);if($href===''||strlen($href)>2048||preg_match('/[\x00-\x20\x7f]/',$href))return null;
  if(str_starts_with($href,'//'))$href=$base['scheme'].':'.$href;
  if(str_starts_with($href,'/'))$href=$base['scheme'].'://'.$base['host'].(isset($base['port'])?':'.$base['port']:'').$href;
  $p=parse_url($href);
  if(!is_array($p)||!isset($p['scheme'],$p['host'])||!in_array(strtolower($p['scheme']),['http','https'],true)||$p['host']===''||isset($p['user'])||isset($p['pass']))return null;
  return $href;
 }
}
