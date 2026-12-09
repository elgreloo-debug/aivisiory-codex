<?php
declare(strict_types=1);
/** Generate Apache public-DocumentRoot routes from the same approved registry. */
$root=dirname(__DIR__);
$data=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
if(($data['schema_version']??null)!==1 || ($data['base_path']??null)!=='/aivisiory')throw new RuntimeException('INVALID_REGISTRY');
$seen=[];$rules=[];
foreach($data['routes'] as $route){
 $path=$route['path']??null;$script=$route['script']??null;
 if(!is_string($path)||!preg_match('~^/[a-z0-9/_-]+(?:/\{(?:id|dataset)\})?$~D',$path)||isset($seen[$path]))throw new RuntimeException('INVALID_ROUTE');
 if(!is_string($script)||!preg_match('~^public/(?:platform-admin/|api/)?[a-z0-9_-]+\.php$~D',$script)||!is_file($root.'/'.$script))throw new RuntimeException('INVALID_TARGET');
 $seen[$path]=true;
 $pattern=preg_quote(ltrim($path,'/'),'~');
 if(str_contains($path,'{id}'))$pattern=str_replace('\\{id\\}','([1-9][0-9]*)',$pattern);
 elseif(str_contains($path,'{dataset}'))$pattern=str_replace('\\{dataset\\}','([a-z0-9_-]+)',$pattern);
 $rules[]='RewriteRule ^'.$pattern.'/?$ '.substr($script,7).' [END,NC]';
}
$contents="# Generated from config/app_clean_routes_v119.json. Do not edit route rules by hand.\nOptions -Indexes -MultiViews\nDirectoryIndex router.php\nRewriteEngine On\nRewriteBase /aivisiory/\nRewriteRule ^$ router.php [END]\n# No direct access to PHP handlers; clean URLs internally dispatch to them.\nRewriteRule (^|/)\\. - [F,END]\nRewriteRule \\.(?:env|ini|log|sql|sqlite|db|bak|md|json|ya?ml|lock|csv|txt|zip|phar|phtml|phps)$ - [F,END,NC]\n".implode("\n",$rules)."\nRewriteRule \\.php$ - [F,END,NC]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^ router.php [END,QSA]\n";
file_put_contents($root.'/public/.htaccess',$contents);
echo 'Generated '.count($rules)." public DocumentRoot routes\n";
