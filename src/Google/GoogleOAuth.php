<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__."/GoogleReadFailure.php";
require_once __DIR__.'/LocalGoogleRead.php';
require_once __DIR__.'/../Http/BoundedResponse.php';

final class GoogleOAuth {
 private const READ = [
  'GSC'=>'https://www.googleapis.com/auth/webmasters.readonly',
  'GA4'=>'https://www.googleapis.com/auth/analytics.readonly',
 ];
 public static function scopes(string $source):array {
  if($source==='BOTH')return [...array_values(self::READ),'openid','email'];
  if(!isset(self::READ[$source]))throw new \InvalidArgumentException('INVALID_RESOURCE_TYPE');
  return [self::READ[$source],'openid','email'];
 }
 public static function checkScope(string $scope,string $source):void {
  $granted=preg_split('/\s+/',trim($scope));
  // Google returns a canonical URL in place of the email alias.
  $granted=array_map(static fn($s)=>$s==='https://www.googleapis.com/auth/userinfo.email'?'email':$s,$granted);
  $expected=self::scopes($source);
  if(array_diff($expected,$granted))throw new \RuntimeException('GOOGLE_SCOPE_MISSING');
  if(array_diff($granted,$expected))throw new \RuntimeException('GOOGLE_SCOPE_UNEXPECTED');
 }
 public static function config():array {
  $id=getenv('AIVISIORY_GOOGLE_CLIENT_ID')?:'';$secret=getenv('AIVISIORY_GOOGLE_CLIENT_SECRET')?:'';
  $redirect=getenv('AIVISIORY_GOOGLE_REDIRECT_URI')?:'';
  $https=filter_var($redirect,FILTER_VALIDATE_URL) && !str_contains($redirect,'@')
    && preg_match('~^https://[^?#]+/(?:google_callback\.php|oauth/google/callback)$~D',$redirect);
  $local=preg_match('~^http://localhost(?::\d+)?/aivisiory/(?:public/google_callback\.php|oauth/google/callback)$~D',$redirect);
  if($id===''||$secret===''||(!$https&&!$local))throw new \RuntimeException('GOOGLE_CONFIG_REQUIRED');
  return [$id,$secret,$redirect];
 }
 public static function begin(array &$session,int $tenant,int $user,int $project,string $source="",string $lang="en"):string {
  LocalGoogleRead::assertEnabled();
  return self::prepareAuthorization($session,$tenant,$user,$project,$source,$lang);
 }
 /** Build local PKCE state only. Never redirects or sends a request. */
 public static function prepareAuthorization(array &$session,int $tenant,int $user,int $project,string $source,string $lang="en"):string {
  $scopes=self::scopes($source);
  [$id,,$redirect]=self::config();
  $state=bin2hex(random_bytes(32));$verifier=self::base64url(random_bytes(32));
  // Keep at most one pending request per source. A second tab may connect the other service.
  $requests=$session['google_oauth_pending']??[];
  $session['google_oauth_pending']=[];
  foreach($requests as $key=>$request){
   if(is_array($request) && in_array($request['source']??'', ['GSC','GA4','BOTH'],true) && $request['source']!==$source
      && ($request['created']??0)>=time()-600) $session['google_oauth_pending'][$key]=$request;
  }
  $session["google_oauth_pending"][$state]=["lang"=>in_array($lang,["ru","uk"],true)?$lang:"en","source"=>$source,'state'=>$state,'verifier'=>$verifier,'tenant'=>$tenant,'user'=>$user,'project'=>$project,'created'=>time()];
  return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$id,'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>implode(' ',$scopes),'access_type'=>'offline','prompt'=>'select_account consent','include_granted_scopes'=>'false','state'=>$state,'code_challenge'=>self::base64url(hash('sha256',$verifier,true)),'code_challenge_method'=>'S256'],'','&',PHP_QUERY_RFC3986);
 }
 public static function consume(array &$session,string $state,int $tenant,int $user):array {
  $p=$session['google_oauth_pending'][$state]??null;
  unset($session['google_oauth_pending'][$state]);
  if(empty($session['google_oauth_pending']))unset($session['google_oauth_pending']);
  if(!is_array($p)||!in_array($p['source']??'', ['GSC','GA4','BOTH'],true))throw new \RuntimeException('OAUTH_STATE_INVALID');
  if(!is_array($p)||!is_string($p['state']??null)||!hash_equals($p['state'],$state)||($p['tenant']??null)!==$tenant||($p['user']??null)!==$user||!is_int($p['created']??null)||time()-$p['created']>600||time()<$p['created']||!is_string($p['verifier']??null)||!preg_match('/^[A-Za-z0-9_-]{43,128}$/D',$p['verifier'])||!is_int($p['project']??null)||($p['project']<1 && !($p['project']===0 && ($p['new_project']??false)===true && $p['source']==='BOTH')))throw new \RuntimeException('OAUTH_STATE_INVALID');
  return $p;
 }
 public static function base64url(string $bytes):string{return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}
 public static function encrypt(string $token):string {
  $key=base64_decode(getenv('AIVISIORY_TOKEN_ENCRYPTION_KEY')?:'',true);
  if($key===false||strlen($key)!==32)throw new \RuntimeException('ENCRYPTION_KEY_REQUIRED');
  $nonce=random_bytes(12);$tag='';$cipher=openssl_encrypt($token,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag,'aivisiory-google-v1');
  if($cipher===false)throw new \RuntimeException('ENCRYPT_FAILED');return base64_encode($nonce.$tag.$cipher);
 }
 public static function decrypt(string $value):string {
  $key=base64_decode(getenv('AIVISIORY_TOKEN_ENCRYPTION_KEY')?:'',true);$raw=base64_decode($value,true);
  if($key===false||strlen($key)!==32||$raw===false||strlen($raw)<29)throw new \RuntimeException('DECRYPT_FAILED');
  $out=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'aivisiory-google-v1');
  if($out===false)throw new \RuntimeException('DECRYPT_FAILED');return $out;
 }
 public static function request(string $url,?array $form=null,?string $token=null):array {
  // Fixed Google hosts only; no user-controlled URL or redirects.
  $parts=parse_url($url);$host=$parts['host']??'';
  if(($parts['scheme']??'')!=='https'||!in_array($host,['oauth2.googleapis.com','www.googleapis.com','analyticsadmin.googleapis.com','openidconnect.googleapis.com'],true)||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['fragment']))throw new \RuntimeException('GOOGLE_ENDPOINT_INVALID');
  LocalGoogleRead::checkEndpoint($url,$form);
  $headers=['Accept: application/json'];if($token!==null)$headers[]='Authorization: Bearer '.$token;
  if($form!==null)$headers[]='Content-Type: application/x-www-form-urlencoded';
  if(!function_exists('curl_init'))throw new \RuntimeException('PHP_CURL_REQUIRED');
  $c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
  if($form!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($form,'','&',PHP_QUERY_RFC3986));}
  $response=\AIVisiory\Http\BoundedResponse::execute($c);$raw=$response['ok']?$response['body']:false;$status=$response['http_status'];curl_close($c);
  GoogleReadFailure::check($response,($form["grant_type"]??null)==="refresh_token");
  if(!is_string($raw)||strlen($raw)>2097152||$status<200||$status>=300)throw new \RuntimeException('GOOGLE_API_UNAVAILABLE');
  $data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);if(!is_array($data))throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');return $data;
 }
 public static function requestJson(string $url,array $payload,string $token):array {
  LocalGoogleRead::checkEndpoint($url,null,true);
  $parts=parse_url($url);
  if(($parts['scheme']??'')!=='https'||!in_array($parts['host']??'',['searchconsole.googleapis.com','analyticsdata.googleapis.com'],true)||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||isset($parts['port']))throw new \RuntimeException('GOOGLE_ENDPOINT_INVALID');
  if(!function_exists('curl_init'))throw new \RuntimeException('PHP_CURL_REQUIRED');
  $body=json_encode($payload,JSON_THROW_ON_ERROR);
  $c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/json','Authorization: Bearer '.$token],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
  $response=\AIVisiory\Http\BoundedResponse::execute($c);curl_close($c);
  require_once __DIR__."/GoogleReportResponse.php";
  return GoogleReportResponse::decode($response,$parts["host"]);
 }
 public static function exchange(string $code,string $verifier):array {
  [$id,$secret,$redirect]=self::config();return self::request('https://oauth2.googleapis.com/token',['code'=>$code,'client_id'=>$id,'client_secret'=>$secret,'redirect_uri'=>$redirect,'grant_type'=>'authorization_code','code_verifier'=>$verifier]);
 }
 public static function refresh(string $refresh):array {
  [$id,$secret]=self::config();return self::request('https://oauth2.googleapis.com/token',['refresh_token'=>$refresh,'client_id'=>$id,'client_secret'=>$secret,'grant_type'=>'refresh_token']);
 }
 public static function validateTokens(array $tokens,string $source):void {
  if(!is_string($tokens['access_token']??null)||strlen($tokens['access_token'])<10||!is_int($tokens['expires_in']??null)||$tokens['expires_in']<1)throw new \RuntimeException('GOOGLE_TOKEN_INVALID');
  self::checkScope(is_string($tokens["scope"]??null)?$tokens["scope"]:"",$source);
 }
 public static function identity(string $accessToken):array {
  $data=self::request('https://openidconnect.googleapis.com/v1/userinfo',null,$accessToken);
  if(!is_string($data['sub']??null)||!preg_match('/^[0-9]{5,255}$/D',$data['sub']))throw new \RuntimeException('GOOGLE_IDENTITY_INVALID');return $data;
 }
}
