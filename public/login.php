<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/Auth.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/LoginGuard.php';require_once __DIR__.'/../src/Account/AccountPage.php';
use AIVisiory\Security\Security;use AIVisiory\Auth\Auth;use AIVisiory\Infrastructure\Db;use AIVisiory\Security\LoginGuard;use AIVisiory\Account\AccountPage;use AIVisiory\Account\AccountText;
require_once __DIR__.'/../src/Account/WorkspaceReturn.php';
use AIVisiory\Account\WorkspaceReturn;
use AIVisiory\Dashboard\ProjectRepository;
Security::headers();header('Referrer-Policy: no-referrer');header('Cache-Control: no-store');header('Content-Type: text/html; charset=UTF-8');
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>16384){http_response_code(413);exit;}
$lang=AccountText::locale($_POST['lang']??$_GET['lang']??'en');
if(getenv('AIVISIORY_PILOT_LIMITS')==='YES'){
 require_once __DIR__.'/../src/Operations/WebTemporaryStorageHealth.php';
 if(AIVisiory\Operations\WebTemporaryStorageHealth::inspect()['requires_attention']){
  http_response_code(503);header('Retry-After: 60');
  echo AccountPage::render('login',$lang,'',AccountText::get($lang)['unavailable'],true,'',false);exit;
 }
}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$resume=WorkspaceReturn::token($_SESSION,($method==='POST'?$_POST:$_GET)['resume']??null);
$t=AccountText::get($lang);$error=false;$message='';
if($method==='POST'&&($_POST['action']??null)==='health_session_cleanup'){
 require_once __DIR__.'/../src/Account/AnonymousSessionCleanup.php';
 try{AIVisiory\Account\AnonymousSessionCleanup::discard($_POST['csrf']??null);http_response_code(204);}
 catch(Throwable $e){http_response_code($e->getMessage()==='ANONYMOUS_SESSION_CLEANUP_FAILED'?503:403);echo 'Forbidden';}
 exit;
}
if($method==='POST'){
 try {
  Security::requireCsrf($_POST['csrf']??null);
  $email=$_POST['email']??'';$password=$_POST['password']??'';$rawTenant=$_POST['tenant_id']??'';
  if(!is_string($email)||!is_string($password)||!is_string($rawTenant))throw new RuntimeException('INVALID_CREDENTIALS');
  $tenant=$rawTenant===''?0:filter_var($rawTenant,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($tenant===false)throw new RuntimeException('INVALID_CREDENTIALS');
  $db=Db::connect();$digest=LoginGuard::digest($email,(int)$tenant,(string)($_SERVER['REMOTE_ADDR']??''),(string)(getenv('AIVISIORY_RATE_SECRET')?:''));
  $identity=LoginGuard::attempt($db,$digest,static fn():array=>Auth::login($db,$email,$password,(int)$tenant));
  $preference=$db->prepare('SELECT locale FROM user_preferences WHERE user_id=?');$preference->execute([$identity['user_id']]);$savedLocale=$preference->fetchColumn();$activeLocale=is_string($savedLocale)&&in_array($savedLocale,['en','ru','uk'],true)?$savedLocale:$lang;
  $destination=WorkspaceReturn::destination($_SESSION,$resume,$identity,$activeLocale,
      static fn($org,$user,$project)=>ProjectRepository::activeProject($db,$org,$user,$project)!==null);
  if(PHP_SAPI==='cli-server' && getenv('AIVISIORY_TEST_PREVIEW_HOST') && getenv('AIVISIORY_ENV')==='test' && !$resume){
   $destination='/aivisiory/analysis-workspace?lang='.rawurlencode($activeLocale);
  }
  $draft=null;
  if(str_starts_with($destination,"/aivisiory/analysis-workspace?") && isset($_SESSION["workspace_keys"][$resume])){
   $draft=["scope"=>$_SESSION["workspace_returns"][$resume],"key"=>$_SESSION["workspace_keys"][$resume]];
  }
  Auth::establish($identity);$_SESSION['notify_signin']=true;$_SESSION['locale']=$activeLocale;
  if($draft!==null)$_SESSION["restore_workspace"]=$draft;
  header('Location: '.$destination,true,303);exit;
 }catch(Throwable $e){$error=true;$message=$t['login_error'];if($e->getMessage()==='CSRF_INVALID'){http_response_code(403);$message=$t['csrf'];}}
}
echo AccountPage::render('login',$lang,Security::csrfToken(),$message,$error,'',true,$resume);
