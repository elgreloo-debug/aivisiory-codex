<?php
declare(strict_types=1);
require_once __DIR__.'/support/ApacheRouteParity.php';
$root=dirname(__DIR__);
$routes=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
assert($routes['schema_version']===1);
$paths=[];$rules=(string)file_get_contents($root.'/.htaccess');
foreach($routes['routes'] as $route){
 assert(!str_contains($route['path'],'.php'));
 assert(!isset($paths[$route['path']]));$paths[$route['path']]=true;
 assert(is_file($root.'/'.$route['script']));
 $pattern=preg_quote(ltrim($route['path'],'/'),'~');
 $pattern=str_replace(['\\{id\\}','\\{dataset\\}'],['([1-9][0-9]*)','([a-z0-9_-]+)'],$pattern);
 $publicRules=(string)file_get_contents($root.'/public/.htaccess');
 ApacheRouteParity::assertRoute($publicRules,$route);
}
assert(isset($paths['/admin/login'],$paths['/admin/readiness'],$paths['/admin/support'],$paths['/dashboard'],$paths['/dashboard/settings'],$paths['/dashboard/support'],$paths['/dashboard/notifications'],$paths['/dashboard/pages/{id}'],$paths['/api/growth/actions'],$paths['/project-seo-comparison'],$paths['/project-seo-comparison-report']));
if(($routes['routes'][array_search('/admin/readiness',array_column($routes['routes'],'path'),true)]['script']??null)!=='public/platform-admin/readiness.php')throw new RuntimeException('ADMIN_READINESS_TARGET_MISMATCH');
assert(str_contains($rules,'RewriteRule \.(?:php|html?'));
echo "v119 clean app route contract OK: ".count($paths)." routes\n";
