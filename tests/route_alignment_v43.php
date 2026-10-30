<?php
declare(strict_types=1);
require __DIR__.'/../src/Routing/RouteResolver.php';
use AIVisiory\Routing\RouteResolver;
$routes=json_decode(file_get_contents(__DIR__.'/../config/routes.json'),true,512,JSON_THROW_ON_ERROR);
$contracts=json_decode(file_get_contents(__DIR__.'/../config/service_execution_contracts_v42.json'),true,512,JSON_THROW_ON_ERROR);
$paths=array_values(array_unique(array_column($contracts,'public_url')));
$n=0;
foreach($paths as $path){
 foreach(['en','ua','ru'] as $lang){
  $url='/aivisiory'.str_replace('{lang}',$lang,$path);
  $r=RouteResolver::resolve($url,$routes,'/aivisiory');
  if(!$r || $r['path']!==$path || $r['language']!==$lang || $r['zone']!=='public')throw new RuntimeException('Route failed: '.$url);
  $n++;
 }
}
foreach(['/aivisiory/fr/features/pagespeed','/aivisiory/ru/features/unknown-feature','/aivisiory/ru//features/pagespeed'] as $url){
 if(RouteResolver::resolve($url,$routes,'/aivisiory')!==null)throw new RuntimeException('Unexpected route: '.$url);
}
foreach($routes as $r){
 if($r['zone']==='operations' && RouteResolver::authorize($r,true,false))throw new RuntimeException('Admin authorization regression');
 if($r['zone']==='customer' && RouteResolver::authorize($r,false,false))throw new RuntimeException('Customer authorization regression');
}
echo "PASS: $n localized service URLs; unknown routes rejected; admin/customer boundaries retained\n";
