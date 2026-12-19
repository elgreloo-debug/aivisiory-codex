<?php
declare(strict_types=1);
/** Semantic static rule check; does not claim that a real Apache deployment was exercised. */
final class ApacheRouteParity {
 public static function assertRoute(string $rules,array $route):void {
  $path=ltrim($route['path'],'/');$sample=str_replace(['{id}','{dataset}'],['7','data_7'],$path);$target=substr($route['script'],7);$found=false;
  foreach(preg_split('/\R/',$rules) as $line){
   if(!preg_match('/^RewriteRule\s+(\S+)\s+(\S+)\s+\[([^\]]+)\]$/',trim($line),$m)||$m[2]!==$target)continue;
   $flags=explode(',',$m[3]);
   $exact=$target==='site_sitemap.php'&&in_array($path,['robots.txt','sitemap.xml'],true);
   if(!in_array('END',$flags,true)||in_array('NC',$flags,true)===$exact)continue;
   $regex='~'.$m[1].'~'.($exact?'D':'iD');
   if(@preg_match($regex,$sample)!==1||preg_match($regex,$sample.'/')!==($exact?0:1))continue;
   if($exact&&preg_match($regex,strtoupper($sample))!==0)throw new RuntimeException('PUBLIC_PATH_CASE');
   foreach(['prefix/'.$sample,$sample.'/extra'] as $bad)if(preg_match($regex,$bad)===1)throw new RuntimeException('APACHE_ROUTE_TOO_BROAD: '.$route['path']);
   if(str_contains($path,'.')&&preg_match($regex,str_replace('.','X',$sample))===1)throw new RuntimeException('APACHE_ROUTE_UNESCAPED_DOT');
   if(str_contains($path,'{id}'))foreach(['0','-1','7x'] as $bad)if(preg_match($regex,str_replace('{id}',$bad,str_replace('{dataset}','data_7',$path)))===1)throw new RuntimeException('APACHE_ROUTE_INVALID_ID');
   $found=true;break;
  }
  if(!$found)throw new RuntimeException('APACHE_ROUTE_MISSING: '.$route['path']);
 }
}
