<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\Integration\ExternalIntegrationPolicy;
require_once __DIR__.'/GoogleOAuth.php';
require_once __DIR__.'/../Integration/ExternalIntegrationPolicy.php';

final class GoogleSignIn {
 public static function available():bool {
  try {
   ExternalIntegrationPolicy::assertApproved('google_signin');
   self::config();
   return true;
  } catch (\RuntimeException) {
   return false;
  }
 }
 public static function config():array {
  $id=getenv('AIVISIORY_GOOGLE_CLIENT_ID')?:'';
  $secret=getenv('AIVISIORY_GOOGLE_CLIENT_SECRET')?:'';
  $redirect=getenv('AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI')?:'';
  if($id===''||$secret===''||!preg_match('~^https://[^/?#]+(?:(?:/[^?#]*)?/google_login_callback\.php|/aivisiory/oauth/google/login-callback)$~D',$redirect)&&!preg_match('~^http://localhost(?::[0-9]+)?/aivisiory/public/google_login_callback\.php$~D',$redirect))throw new \RuntimeException('GOOGLE_LOGIN_CONFIG_REQUIRED');
  if(getenv('AIVISIORY_ENV')==='production'){
   $base=rtrim((string)getenv('AIVISIORY_PUBLIC_URL'),'/');
   if(!preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?/aivisiory$~iD',$base)
    ||!in_array($redirect,[$base.'/oauth/google/login-callback',$base.'/public/google_login_callback.php',$base.'/google_login_callback.php'],true))
    throw new \RuntimeException('GOOGLE_LOGIN_CONFIG_REQUIRED');
  }
  return [$id,$secret,$redirect];
 }
 public static function begin(array &$session,?array $linkIdentity=null):string {
  ExternalIntegrationPolicy::assertApproved('google_signin');
  return self::prepareAuthorization($session,$linkIdentity);
 }
 /** Build local PKCE state only. Never redirects or sends a request. */
 public static function prepareAuthorization(array &$session,?array $linkIdentity=null):string {
  [$id,,$redirect]=self::config();$state=bin2hex(random_bytes(32));$verifier=GoogleOAuth::base64url(random_bytes(32));
  $session['google_login_pending']=['state'=>$state,'verifier'=>$verifier,'created'=>time(),'link_identity'=>$linkIdentity];
  return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$id,'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>'openid email','prompt'=>'select_account','state'=>$state,'code_challenge'=>GoogleOAuth::base64url(hash('sha256',$verifier,true)),'code_challenge_method'=>'S256'],'','&',PHP_QUERY_RFC3986);
 }
 public static function consumePending(array &$session,string $state):array {
  $pending=$session['google_login_pending']??null;unset($session['google_login_pending']);
  if(!is_array($pending)||!is_string($pending['state']??null)||!hash_equals($pending['state'],$state)||!is_int($pending['created']??null)||$pending['created']>time()||time()-$pending['created']>600||!is_string($pending['verifier']??null)||!preg_match('/^[A-Za-z0-9_-]{43,128}$/D',$pending['verifier'])||!(($pending['link_identity']??null)===null||(is_array($pending['link_identity'])&&is_int($pending['link_identity']['tenant_id']??null)&&is_int($pending['link_identity']['user_id']??null))))throw new \RuntimeException('GOOGLE_LOGIN_STATE_INVALID');
  return $pending;
 }
 public static function consume(array &$session,string $state):string {return self::consumePending($session,$state)['verifier'];}
 public static function exchange(string $code,string $verifier):array {
  [$id,$secret,$redirect]=self::config();return GoogleOAuth::request('https://oauth2.googleapis.com/token',['code'=>$code,'client_id'=>$id,'client_secret'=>$secret,'redirect_uri'=>$redirect,'grant_type'=>'authorization_code','code_verifier'=>$verifier]);
 }
 public static function verifiedProfile(array $profile):array {
  $sub=$profile['sub']??null;$email=$profile['email']??null;
  if(!is_string($sub)||!preg_match('/^[0-9]{5,255}$/D',$sub)||!is_string($email)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||($profile['email_verified']??false)!==true)throw new \RuntimeException('GOOGLE_LOGIN_IDENTITY_INVALID');
  return [$sub,strtolower($email)];
 }
}
