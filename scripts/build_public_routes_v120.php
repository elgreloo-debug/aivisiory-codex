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
// Both supported mounts use the same approved handlers. END prevents a second
// rewrite pass from mistaking an internal dispatch for a direct PHP request.
function apacheRules(array $publicXml,array $rules,bool $projectRoot):string {
 $prefix=$projectRoot?'public/':'';
 $header="# Generated from config/app_clean_routes_v119.json. Do not edit route rules by hand.\nOptions -Indexes -MultiViews\nDirectoryIndex {$prefix}router.php\nRewriteEngine On\nRewriteBase /aivisiory/\n";
 $deny=$projectRoot?'RewriteRule ^(?:\.git|\.svn|config|content|docs|sql|src|tests|vendor|node_modules|storage|private|backups|tmp|logs|migrations|scripts|verification|infra|audit|resources|tools|public)(?:/|$) - [F,END,NC]'."\n":'';
 if($projectRoot){
  $dispatch=static function(string $rule):string {
   [$directive,$pattern,$target,$flags]=explode(' ',$rule);
   return "$directive $pattern public/$target $flags";
  };
  $publicXml=array_map($dispatch,$publicXml);
  $rules=array_map($dispatch,$rules);
 }
 return $header.$deny.'RewriteRule (^|/)\. - [F,END]'."\n"
  .implode("\n",$publicXml)."\n"
  .'RewriteRule \.(?:env|ini|log|sql|sqlite|db|bak|backup|old|orig|inc|md|json|ya?ml|xml|lock|csv|txt|zip|tar|gz|phar|phtml|phps|sh|bat|ps1|py)$ - [F,END,NC]'."\n"
  .implode("\n",$rules)."\n"
  .($projectRoot?'RewriteRule \.(?:php|html?|cgi|pl|asp|aspx)$ - [F,END,NC]':'RewriteRule \.php$ - [F,END,NC]')."\n"
  .'RewriteRule ^assets/(.+\.(?:css|js|svg|png|jpe?g|webp|gif|ico|woff2?))$ '.($projectRoot?'public/assets/$1':'-').' [END,NC]'."\n"
  ."RewriteRule ^ {$prefix}router.php [END,QSA]\n";
}
foreach(['public/.htaccess'=>false,'.htaccess'=>true] as $file=>$projectRoot){
 $contents=apacheRules($publicXml,$rules,$projectRoot);
 $target=$root.'/'.$file;
 if($check){
  if(file_get_contents($target)!==$contents){fwrite(STDERR,"PUBLIC_ROUTES_DRIFT $file\n");exit(1);}
 }elseif(file_put_contents($target,$contents)!==strlen($contents))throw new RuntimeException('ROUTE_WRITE_FAILED');
}
echo ($check?'Verified ':'Generated ').count($seen)." routes for both Apache mounts\n";
