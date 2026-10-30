<?php
declare(strict_types=1);
namespace AIVisiory\Routing;
use AIVisiory\Registry\Registry;
final class HttpKernel {
 public static function dispatch(string $uri,string $base,bool $authenticated=false,bool $operator=false):array {
  $route=RouteResolver::resolve($uri,Registry::read('routes'),$base);
  if($route===null)return ['status'=>404,'route'=>null];
  if(!RouteResolver::authorize($route,$authenticated,$operator))return ['status'=>$authenticated?403:401,'route'=>$route];
  return ['status'=>200,'route'=>$route];
 }
}
