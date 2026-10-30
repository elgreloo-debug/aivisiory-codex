<?php
declare(strict_types=1);
namespace AIVisiory\Crawl;
/** URI resolution only. Network admission and DNS validation are a separate mandatory step. */
final class UrlReference {
 public static function absolute(string $url):string {
  if(strlen($url)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$url))throw new \InvalidArgumentException('INVALID_REFERENCE');
  $u=parse_url($url);if(!is_array($u)||!isset($u['scheme'],$u['host'])||isset($u['user'])||isset($u['pass'])||!in_array(strtolower($u['scheme']),['http','https'],true)||!filter_var($url,FILTER_VALIDATE_URL))throw new \InvalidArgumentException('INVALID_REFERENCE');
  $scheme=strtolower($u['scheme']);$host=strtolower(rtrim($u['host'],'.'));$port=$u['port']??($scheme==='https'?443:80);
  return $scheme.'://'.$host.(($scheme==='https'&&$port===443)||($scheme==='http'&&$port===80)?'':':'.$port).self::dots($u['path']??'/').(isset($u['query'])?'?'.$u['query']:'');
 }
 public static function resolve(string $base,string $ref):string {
  $base=self::absolute($base);if(strlen($ref)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$ref))throw new \InvalidArgumentException('INVALID_REFERENCE');
  $r=parse_url($ref);if($r===false)throw new \InvalidArgumentException('INVALID_REFERENCE');$b=parse_url($base);
  if(isset($r['scheme']))return self::absolute($ref);
  if(str_starts_with($ref,'//'))return self::absolute($b['scheme'].':'.$ref);
  $path=$r['path']??'';$query=$r['query']??null;
  if($path===''){$path=$b['path'];if($query===null)$query=$b['query']??null;}
  elseif($path[0]!=='/')$path=substr($b['path'],0,(int)strrpos($b['path'],'/')+1).$path;
  return self::absolute(self::origin($base).$path.($query!==null?'?'.$query:''));
 }
 public static function origin(string $url):string {$u=parse_url(self::absolute($url));return $u['scheme'].'://'.$u['host'].(isset($u['port'])?':'.$u['port']:'');}
 private static function dots(string $path):string {
  if($path==='')return '/';$out='';
  while($path!==''){
   if(str_starts_with($path,'../'))$path=substr($path,3);
   elseif(str_starts_with($path,'./'))$path=substr($path,2);
   elseif(str_starts_with($path,'/./'))$path=substr($path,2);
   elseif($path==='/.')$path='/';
   elseif(str_starts_with($path,'/../')){$path=substr($path,3);$out=substr($out,0,(int)strrpos($out,'/'));}
   elseif($path==='/..'){$path='/';$out=substr($out,0,(int)strrpos($out,'/'));}
   elseif($path==='.'||$path==='..')$path='';
   else{$at=strpos($path,'/',$path[0]==='/'?1:0);if($at===false){$out.=$path;$path='';}else{$out.=substr($path,0,$at);$path=substr($path,$at);}}
  }
  return $out===''?'/':$out;
 }
}
