<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Auth.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleSignIn.php';require_once __DIR__.'/../src/Google/GoogleSignInRepository.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Auth\Auth;use AIVisiory\Google\GoogleOAuth;use AIVisiory\Google\GoogleSignIn;use AIVisiory\Google\GoogleSignInRepository;
Security::headers();header('Cache-Control: no-store');$secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';if(session_status()!==PHP_SESSION_ACTIVE)session_start(Security::sessionOptions($secure));
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit;}
try{
 $pending=GoogleSignIn::consumePending($_SESSION,is_string($_GET['state']??null)?$_GET['state']:'');
 if(isset($_GET['error']))throw new RuntimeException('GOOGLE_LOGIN_DENIED');
 $code=is_string($_GET['code']??null)?$_GET['code']:'';if(strlen($code)<8||strlen($code)>4096)throw new RuntimeException('GOOGLE_LOGIN_CODE_INVALID');
 $tokens=GoogleSignIn::exchange($code,$pending['verifier']);
 if(!is_string($tokens['access_token']??null))throw new RuntimeException('GOOGLE_LOGIN_TOKEN_INVALID');
 $profile=GoogleOAuth::request('https://www.googleapis.com/oauth2/v3/userinfo',null,$tokens['access_token']);
 [$sub,$email]=GoogleSignIn::verifiedProfile($profile);
 if(is_array($pending['link_identity']??null)){
  SessionGuard::touch();$identity=SessionGuard::validate($_SESSION,time());
  if($identity!==$pending['link_identity'])throw new RuntimeException('LINK_SESSION_CHANGED');
  GoogleSignInRepository::link(Db::connect(),$identity['tenant_id'],$identity['user_id'],$sub,$email);
  header('Location: /aivisiory/dashboard?google_linked=1',true,303);exit;
 }
 $identity=GoogleSignInRepository::resolve(Db::connect(),$sub,$email);
 Auth::establish($identity);header('Location: /aivisiory/dashboard',true,303);
}catch(Throwable $e){error_log('Google login callback: '.get_class($e));http_response_code(403);header('Content-Type: text/plain; charset=UTF-8');echo 'Не удалось войти через Google. Если email уже зарегистрирован, войдите прежним способом.';}
