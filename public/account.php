<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Account/AccountLifecycle.php';require_once __DIR__.'/../src/Account/AccountPage.php';
use AIVisiory\Security\Security;use AIVisiory\Infrastructure\Db;use AIVisiory\Account\AccountLifecycle;use AIVisiory\Account\AccountPage;use AIVisiory\Account\AccountText;
Security::headers();header('Referrer-Policy: no-referrer');header('Cache-Control: no-store');header('Content-Type: text/html; charset=UTF-8');
$method=$_SERVER['REQUEST_METHOD']??'';if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>16384){http_response_code(413);exit;}
$path=rtrim((string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/');
$modes=['register'=>'register','forgot-password'=>'forgot','verify-email'=>'verify','reset-password'=>'reset','resend-verification'=>'resend'];
$leaf=basename($path);$mode=$modes[$leaf]??null;
if($mode===null&&preg_match('~/aivisiory/(?:en|ru|ua)/register$~D',$path))$mode='register';
if($mode===null){http_response_code(404);exit;}
$lang=AccountText::locale($_POST['lang']??$_GET['lang']??(preg_match('~/aivisiory/(en|ru|ua)/~',$path,$m)?$m[1]:'en'));
if(getenv('AIVISIORY_PILOT_LIMITS')==='YES'){
 require_once __DIR__.'/../src/Operations/WebTemporaryStorageHealth.php';
 if(AIVisiory\Operations\WebTemporaryStorageHealth::inspect()['requires_attention']){
  http_response_code(503);header('Retry-After: 60');
  echo AccountPage::render($mode,$lang,'',AccountText::get($lang)['unavailable'],true,'',false);exit;
 }
}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$t=AccountText::get($lang);$message='';$error=false;$token=$_POST['token']??$_GET['token']??'';
if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))$token='';
if($method==='POST'){
 try {
  Security::requireCsrf($_POST['csrf']??null);
  if(!preg_match('~^application/x-www-form-urlencoded(?:\s*;|$)~i',(string)($_SERVER['CONTENT_TYPE']??'')))throw new InvalidArgumentException('INVALID_FORM');
  $email=$_POST['email']??'';$password=$_POST['password']??'';$confirm=$_POST['password_confirm']??'';
  if(!is_string($email)||!is_string($password)||!is_string($confirm))throw new InvalidArgumentException('INVALID_FORM');
  if(in_array($mode,['register','reset'],true)&&!hash_equals($password,$confirm))throw new InvalidArgumentException('INVALID_PASSWORD');
  $db=Db::connect();AccountLifecycle::throttle($db,in_array($mode,['verify','reset'],true)?'token':$mode,(string)($_SERVER['REMOTE_ADDR']??''));
  match($mode){
   'register'=>AccountLifecycle::register($db,$email,$password,$lang),
   'forgot'=>AccountLifecycle::request($db,$email,'reset',$lang),
   'resend'=>AccountLifecycle::request($db,$email,'verify',$lang),
   'verify'=>AccountLifecycle::consume($db,'verify',$token),
   'reset'=>AccountLifecycle::consume($db,'reset',$token,$password),
  };
  $message=$t[$mode==='verify'?'verified':($mode==='reset'?'changed':'accepted')];
 }catch(InvalidArgumentException $e){http_response_code(422);$message=$t[$e->getMessage()==='INVALID_ACCOUNT_TOKEN'?'invalid_token':'invalid'];$error=true;}
 catch(Throwable $e){$code=$e->getMessage();http_response_code($code==='CSRF_INVALID'?403:($code==='ACCOUNT_RATE_LIMIT'?429:503));if($code==='ACCOUNT_RATE_LIMIT')header('Retry-After: 900');$message=$t[$code==='CSRF_INVALID'?'csrf':($code==='ACCOUNT_RATE_LIMIT'?'limited':'unavailable')];$error=true;}
}
echo AccountPage::render($mode,$lang,Security::csrfToken(),$message,$error,$token);
