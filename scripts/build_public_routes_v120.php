<?php
declare(strict_types=1);
/** Generate Apache public-DocumentRoot routes from the same approved registry. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$check=($argv[1]??null)==='--check';
if(count($argv)>($check?2:1))throw new RuntimeException('INVALID_ARGUMENTS');
$root=dirname(__DIR__);
$data=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
if(($data['schema_version']??null)!==1 || ($data['base_path']??null)!=='/aivisiory')throw new RuntimeException('INVALID_REGISTRY');
$seen=[];$rules=[];$publicXml=[];
foreach($data['routes'] as $route){
 $path=$route['path']??null;$script=$route['script']??null;
 $xml=$path==='/blog-sitemap.xml'&&$script==='public/blog_sitemap.php'&&($route['zone']??null)==='public';
 $site=in_array($path,['/robots.txt','/sitemap.xml'],true)&&$script==='public/site_sitemap.php'&&($route['zone']??null)==='public';
 if(!is_string($path)||(!$xml&&!$site&&!preg_match('~^/[a-z0-9/_-]+(?:/\{(?:id|dataset)\})?$~D',$path))||isset($seen[$path]))throw new RuntimeException('INVALID_ROUTE');
 if(!is_string($script)||!preg_match('~^public/(?:platform-admin/|api/)?[a-z0-9_-]+\.php$~D',$script)||!is_file($root.'/'.$script))throw new RuntimeException('INVALID_TARGET');
 $seen[$path]=true;
 // Only these exact metadata routes may precede the extension deny rule.
 if($site){$publicXml[]='RewriteRule ^'.preg_quote(substr($path,1),'~').'$ site_sitemap.php [END]';continue;}
 // Never allow arbitrary dotted routes or other XML artifacts through the generator.
 if($xml){$publicXml[]='RewriteRule ^blog-sitemap\.xml/?$ blog_sitemap.php [END,NC]';continue;}
 $pattern=preg_quote(ltrim($path,'/'),'~');
 if(str_contains($path,'{id}'))$pattern=str_replace('\\{id\\}','([1-9][0-9]*)',$pattern);
 elseif(str_contains($path,'{dataset}'))$pattern=str_replace('\\{dataset\\}','([a-z0-9_-]+)',$pattern);
 $rules[]='RewriteRule ^'.$pattern.'/?$ '.substr($script,7).' [END,NC]';
}
$contents="# Generated from config/app_clean_routes_v119.json. Do not edit route rules by hand.\nOptions -Indexes -MultiViews\nDirectoryIndex router.php\nRewriteEngine On\nRewriteBase /aivisiory/\nRewriteRule ^$ router.php [END,QSA]\n# No direct access to PHP handlers; clean URLs internally dispatch to them.\nRewriteRule (^|/)\\. - [F,END]\n".($publicXml?implode("\n",$publicXml)."\n":'')."RewriteRule \\.(?:env|ini|log|sql|sqlite|db|bak|md|json|ya?ml|xml|lock|csv|txt|zip|phar|phtml|phps)$ - [F,END,NC]\n".implode("\n",$rules)."\nRewriteRule \\.php$ - [F,END,NC]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^ router.php [END,QSA]\n";
$target=$root.'/public/.htaccess';
if($check){
 if(file_get_contents($target)!==$contents){fwrite(STDERR,"PUBLIC_ROUTES_DRIFT\n");exit(1);}
 echo 'Verified '.count($seen)." public DocumentRoot routes\n";exit(0);
}
if(file_put_contents($target,$contents)!==strlen($contents))throw new RuntimeException('ROUTE_WRITE_FAILED');
echo 'Generated '.count($seen)." public DocumentRoot routes\n";
