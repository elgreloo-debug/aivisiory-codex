<?php
declare(strict_types=1);
require_once __DIR__."/../src/MigrationInventory.php";
use AIVisiory\Infrastructure\MigrationInventory;
// Read-only structural audit. Never loads application entrypoints or connects to providers.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
$errors=[];$warnings=[];$checks=0;
$fail=static function(string $message) use (&$errors):void {$errors[]=$message;};
$check=static function(bool $ok,string $message) use (&$checks,$fail):void {$checks++;if(!$ok)$fail($message);};
$registry=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
$routes=$registry['routes']??[];$paths=[];$scripts=[];
$htRoot=(string)file_get_contents($root.'/.htaccess');
$htPublic=(string)file_get_contents($root.'/public/.htaccess');
foreach($routes as $r){
 $path=$r['path']??null;$script=$r['script']??null;
 // Only allow the registered exception paths with their matching handlers.
 $publicSitemap=is_string($path)&&is_string($script)&&(['/blog-sitemap.xml'=>'public/blog_sitemap.php','/robots.txt'=>'public/site_sitemap.php','/sitemap.xml'=>'public/site_sitemap.php'][$path]??null)===$script;
 $check(is_string($path)&&($publicSitemap||preg_match('~^/[a-z0-9][a-z0-9/_-]*(?:/\{(?:id|dataset)\})?$~D',$path)===1),'Invalid clean route: '.json_encode($path));
 $check(is_string($script)&&preg_match('~^public/[a-z0-9/_-]+\.php$~D',$script)===1&&is_file($root.'/'.$script),'Missing/unsafe handler for '.(string)$path);
 if(is_string($path)){$check(!isset($paths[$path]),'Duplicate route '.$path);$paths[$path]=true;}
 if(is_string($script)){// Several clean URLs intentionally share an authorized handler.
 $scripts[$script]=true;}
 // Apache rules may escape hyphens; check normalized target and anchored route.
 if(is_string($script)){
  $target=substr($script,7);
  $check(str_contains($htRoot,'public/'.$target)||str_contains($htRoot,'RewriteRule ^ public/router.php [L,QSA]'),'Root DocumentRoot lacks dispatch for '.$target);
  if($target==='site_sitemap.php'&&$publicSitemap){
   $rule='RewriteRule ^'.preg_quote(ltrim($path,'/'),'~').'$ site_sitemap.php [END]';
   $check(in_array($rule,preg_split('/\R/',$htPublic),true),'Missing exact public rule for '.$path);
  }else{
   $check(str_contains($htPublic,' '.$target.' [END,NC]'),'Public DocumentRoot lacks '.$target);
  }
 }
}
$check(str_contains($htRoot,'RewriteRule \.(?:php|html?|cgi|pl|asp|aspx)$ - [F,END,NC]'),'Root DocumentRoot must deny direct PHP');
$check(str_contains($htPublic,'RewriteRule \\.php$ - [F,END,NC]'),'Public DocumentRoot must deny direct PHP');
foreach(glob($root.'/public/assets/js/*.js')?:[] as $file){
 $source=(string)file_get_contents($file);
 $check(preg_match('~(?:fetch\(|form\[action=)[^\n]*\.php~',$source)!==1,'Legacy PHP endpoint in '.basename($file));
}
foreach(glob($root.'/public/*.php')?:[] as $file){
 $source=(string)file_get_contents($file);
 preg_match_all('~(?:href|src|action)\s*=\s*["\']([^"\']+)["\']~',$source,$matches);
 foreach($matches[1] as $value){
  if(preg_match('~^(?:\.\./|\./)?assets/~',$value))$fail('Relative asset on clean URL in '.basename($file).': '.$value);
  if(preg_match('~^[a-z][a-z0-9_-]*\.php(?:\?|$)~i',$value))$fail('Legacy PHP link in '.basename($file).': '.$value);
 }
}
$migrations=glob($root.'/sql/[0-9][0-9][0-9]_*.sql')?:[];sort($migrations,SORT_STRING);
$numbers=array_map(static fn(string $p):int=>(int)substr(basename($p),0,3),$migrations);
$check(MigrationInventory::matches($migrations),'SQL migration inventory differs from the reviewed manifest');
$services=json_decode((string)file_get_contents($root.'/config/services.json'),true,512,JSON_THROW_ON_ERROR);
$check(count($services)===35,'Expected 35 services');
$result=['status'=>$errors?'FAIL':'PASS','checks'=>$checks,'routes'=>count($routes),'services'=>count($services),'migrations'=>count($migrations),'errors'=>$errors,'warnings'=>$warnings,'limitations'=>['No Apache rewrite execution','No MySQL transaction tests','No browser/OAuth/PayPal/provider E2E']];
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
exit($errors?1:0);
