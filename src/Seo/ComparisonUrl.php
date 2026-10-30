<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Identity for comparing supplied HTTP URLs, not a claim about search-engine canonicalization. */
final class ComparisonUrl {
 public static function key(string $url):string {
  if($url===''||strlen($url)>2048||preg_match('/[\x00-\x20\x7f]/',$url)||filter_var($url,FILTER_VALIDATE_URL)===false)throw new \InvalidArgumentException('INVALID_COMPARISON_URL');
  $p=parse_url($url);
  if(!is_array($p)||!isset($p['host'],$p['scheme'])||isset($p['user'])||isset($p['pass']))throw new \InvalidArgumentException('INVALID_COMPARISON_URL');
  $scheme=strtolower($p['scheme']);if(!in_array($scheme,['http','https'],true))throw new \InvalidArgumentException('INVALID_COMPARISON_URL');
  $host=strtolower(rtrim($p['host'],'.'));if($host==='')throw new \InvalidArgumentException('INVALID_COMPARISON_URL');
  $port=$p['port']??null;$portPart=$port!==null&&!(($scheme==='http'&&$port===80)||($scheme==='https'&&$port===443))?':'.$port:'';
  $path=$p['path']??'/';$parts=[];
  foreach(explode('/',$path) as $part){if($part===''||$part==='.')continue;if($part==='..'){array_pop($parts);continue;}$parts[]=$part;}
  $normalized='/'.implode('/',$parts);// For this local graph, treat a trailing slash as the same selected-page identity.
  // This does not assert that the live server redirects or canonicalizes it.
  return $scheme.'://'.$host.$portPart.$normalized.(isset($p['query'])?'?'.$p['query']:'');
 }
}
