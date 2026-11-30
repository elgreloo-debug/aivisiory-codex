<?php
declare(strict_types=1);
namespace AIVisiory\Routing;
final class RouteResolver {
 public static function resolve(string $uri,array $routes,string $base='/aivisiory'): ?array {
  $path=parse_url($uri,PHP_URL_PATH);
  if(!is_string($path))return null;
  $base='/'.trim($base,'/');
  if($base!=='/' && $path!==$base && !str_starts_with($path,$base.'/'))return null;
  if($base!=='/')$path=substr($path,strlen($base));
  $path=$path===''?'/':$path;
  if(preg_match('~%(?:2f|5c|00)|\\|//~i',$path))return null;
  usort($routes,static fn($a,$b)=>substr_count($a['path'],'{')<=>substr_count($b['path'],'{'));
  foreach($routes as $route){
   $pattern=preg_quote($route['path'],'~');
   $pattern=str_replace('\{lang\}','(?P<lang>en|ru|ua)',$pattern);
   $pattern=str_replace('\{slug\}','(?P<slug>[a-z0-9-]+)',$pattern);
   $pattern=str_replace('\{id\}','(?P<id>[0-9]+)',$pattern);
   $pattern=str_replace('\{dataset\}','(?P<dataset>[a-z0-9_-]+)',$pattern);
   if(preg_match('~^'.$pattern.'/?$~D',$path,$m)){
    $route['language']=$m['lang']??null;
    $route['params']=[];
    foreach(['slug','id','dataset'] as $name)if(isset($m[$name])&&$m[$name]!=='')$route['params'][$name]=$m[$name];
    return $route;
   }
  }
  // Unprefixed English URLs are aliases only for localized public routes.
  if(!preg_match('~^/(?:en|ru|ua)(?:/|$)~D',$path)){
   $localizedPublic=array_filter($routes,static fn(array $route):bool=>
    ($route['zone']??null)==='public'&&str_starts_with($route['path'],'/{lang}/'));
   return self::resolve('/en'.$path,$localizedPublic,'/');
  }
  return null;
 }
 public static function authorize(array $route,bool $authenticated,bool $operator):bool {
  if(($route['zone']??'')==='auth')return true;
  if(($route['zone']??'')==='operations')return $authenticated && $operator;
  if(($route['zone']??'')==='customer')return $authenticated;
  return ($route['zone']??'')==='public' && ($route['permission']??'')==='anonymous';
 }
}
