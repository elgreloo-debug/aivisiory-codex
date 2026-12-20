<?php
declare(strict_types=1);
/** Local PHP HTTP server only. Production uses public/.htaccess. */
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
// Owner-only HTTPS test preview. Never infer trust from forwarded request headers.
$previewHost=getenv('AIVISIORY_TEST_PREVIEW_HOST');
if($previewHost!==false){
 if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!preg_match('~^[a-f0-9]{32}--3000--preview\.chatgpt\.site$~D',$previewHost)
    ||($_SERVER['HTTP_HOST']??'')!==$previewHost||($_SERVER['SERVER_PORT']??0)!=3000){
  http_response_code(403);exit;
 }
 $_SERVER['HTTPS']='on';
 ini_set('session.name','AIVPreview');
 ini_set('session.cookie_secure','1');
 if(($_SERVER['REQUEST_URI']??'')==='/'){header('Location: /aivisiory/login?lang=ru',true,303);exit;}
}
$root=dirname(__DIR__);
$registry=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
$path=rawurldecode((string)parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH));
$base=$registry['base_path'];
if(!str_starts_with($path,$base.'/')){http_response_code(404);exit;}
$relative=substr($path,strlen($base));
if(preg_match('~(?:^|/)\.|[\\\\\x00-\x1f]~',$relative)){http_response_code(403);exit;}
foreach($registry['routes'] as $route){
 $routePattern=preg_quote((string)$route['path'],'~');
 if(str_contains($routePattern,'\\{id\\}'))$routePattern=str_replace('\\{id\\}','([1-9][0-9]*)',$routePattern);
 if(str_contains($routePattern,'\\{dataset\\}'))$routePattern=str_replace('\\{dataset\\}','([a-z0-9_-]+)',$routePattern);
 if(preg_match('~^'.$routePattern.'/?$~D',rtrim($relative,'/'),$matches)){
  require $root.'/'.$route['script'];return;
 }
}
if(str_starts_with($relative,'/assets/')){
 $file=realpath($root.'/public'.$relative);$assetRoot=realpath($root.'/public/assets').DIRECTORY_SEPARATOR;
 if($file&&str_starts_with($file,$assetRoot)&&is_file($file)&&preg_match('/\.(css|js|svg|png|jpe?g|webp|gif|ico|woff2?)$/i',$file,$m)){
  $types=['css'=>'text/css','js'=>'application/javascript','svg'=>'image/svg+xml','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif','ico'=>'image/x-icon','woff'=>'font/woff','woff2'=>'font/woff2'];
  header('Content-Type: '.$types[strtolower($m[1])]);header('X-Content-Type-Options: nosniff');readfile($file);return;
 }
 http_response_code(404);return;
}
if(preg_match('/\.(?:php|html?|env|ini|log|sql|md|json|zip|py|sh)$/i',$relative)){http_response_code(403);return;}
require $root.'/public/router.php';
