<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Extract absolute same-origin HTTP(S) destinations from the fetched HTML only. */
final class TrustedInternalLinks {
 public static function extract(string $html,string $url):array {
  if(!class_exists('DOMDocument'))throw new \RuntimeException('DOM_EXTENSION_REQUIRED');
  $base=parse_url($url);if(!is_array($base)||!isset($base['host'],$base['scheme'])||!in_array(strtolower($base['scheme']),['http','https'],true))throw new \InvalidArgumentException('INVALID_URL');
  $doc=new \DOMDocument();$old=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  $xp=new \DOMXPath($doc);$out=[];
  foreach($xp->query('//a[@href]') as $node){
   $href=trim($node->getAttribute('href'));if($href===''||strlen($href)>2048||preg_match('/[\x00-\x20\x7f]/',$href)||$href[0]==='#')continue;
   if(str_starts_with($href,'//'))$href=$base['scheme'].':'.$href;
   $p=parse_url($href);if($p===false||isset($p['user'])||isset($p['pass'])||(isset($p['scheme'])&&!in_array(strtolower($p['scheme']),['http','https'],true)))continue;
   if(isset($p['host'])&&strtolower(rtrim($p['host'],'.'))!==strtolower(rtrim($base['host'],'.')))continue;
   if(!isset($p['host'])){
    if(str_starts_with($href,'?'))$path=$base['path']??'/';
    elseif(str_starts_with($href,'/'))$path=$p['path']??'/';
    elseif(!isset($p['scheme']))$path=(preg_replace('~/[^/]*$~','/',$base['path']??'/')?:'/').($p['path']??'');
    else continue;
    $parts=[];foreach(explode('/',$path) as $part){if($part===''||$part==='.')continue;if($part==='..')array_pop($parts);else $parts[]=$part;}
    $path='/'.implode('/',$parts);if(str_ends_with($p['path']??'','/')&&$path!=='/')$path.='/';
    $href=$base['scheme'].'://'.$base['host'].(isset($base['port'])?':'.$base['port']:'').$path.(isset($p['query'])?'?'.$p['query']:'');
   }
   if(filter_var($href,FILTER_VALIDATE_URL)!==false)$out[$href]=true;
   if(count($out)>20000)throw new \InvalidArgumentException('TOO_MANY_LINK_TARGETS');
  }
  return array_keys($out);
 }
}
