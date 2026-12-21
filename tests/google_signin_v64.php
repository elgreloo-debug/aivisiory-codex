<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleSignIn.php';
use AIVisiory\Google\GoogleSignIn;
function check(bool $condition,string $name):void{if(!$condition)throw new RuntimeException($name);}
check(GoogleSignIn::verifiedProfile(['sub'=>'123456789012','email'=>'Test@Example.com','email_verified'=>true])===['123456789012','test@example.com'],'verified profile');
foreach([['sub'=>'123456789012','email'=>'a@b.com','email_verified'=>false],['sub'=>'bad','email'=>'a@b.com','email_verified'=>true]] as $bad){try{GoogleSignIn::verifiedProfile($bad);throw new RuntimeException('accepted bad profile');}catch(RuntimeException $e){check($e->getMessage()!=='accepted bad profile','bad profile rejected');}}
putenv('AIVISIORY_GOOGLE_CLIENT_ID=client');putenv('AIVISIORY_GOOGLE_CLIENT_SECRET=secret');putenv('AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI=http://localhost/aivisiory/public/google_login_callback.php');
$session=[];$url=GoogleSignIn::prepareAuthorization($session);check(str_contains($url,'scope=openid%20email'),'minimal scopes');check(!str_contains($url,'webmasters.readonly'),'no analytics scopes');$state=$session['google_login_pending']['state'];check(strlen(GoogleSignIn::consume($session,$state))>30,'consume');try{GoogleSignIn::consume($session,$state);throw new RuntimeException('replay accepted');}catch(RuntimeException $e){check($e->getMessage()!=='replay accepted','replay rejected');}


// Production entry remains disabled; pure PKCE preparation is not live approval.
try{GoogleSignIn::begin($session);throw new RuntimeException('UNAPPROVED_OAUTH_STARTED');}catch(RuntimeException $e){check($e->getMessage()==='EXTERNAL_INTEGRATION_NOT_APPROVED','production OAuth fail-closed');}

putenv('AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI=https://example.org/aivisiory/oauth/google/login-callback');
check(GoogleSignIn::config()[2]==='https://example.org/aivisiory/oauth/google/login-callback','clean HTTPS callback');
check(!GoogleSignIn::available(),'configured credentials do not authorize external traffic');
require_once __DIR__.'/../src/Account/AccountPage.php';
foreach(['en','ru','uk'] as $language)foreach(['login','register'] as $mode){
 $html=\AIVisiory\Account\AccountPage::render($mode,$language,str_repeat('a',64));
 check(str_contains($html,'name="password"')&&!str_contains($html,'google-login-start'),'unavailable OAuth hidden');
}
echo "google_signin_v64 PASS\n";
