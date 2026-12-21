<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleSignIn.php';
require_once __DIR__.'/../src/Account/AccountPage.php';
require_once __DIR__.'/../src/AI/GroqJobRuntime.php';
use AIVisiory\Integration\ExternalIntegrationPolicy as Policy;
use AIVisiory\AI\GroqJobRuntime as Jobs;
use AIVisiory\Google\GoogleSignIn as Google;
use AIVisiory\Account\AccountPage;
function expectActivation(bool $ok):void {if(!$ok)throw new RuntimeException('Unexpected integration availability');}
foreach(['GOOGLE_SIGNIN_APPROVED','GROQ_JOBS_APPROVED','GROQ_TEST_MODE','DISPOSABLE_DB','GOOGLE_CLIENT_ID','GOOGLE_CLIENT_SECRET','GOOGLE_LOGIN_REDIRECT_URI'] as $key)putenv('AIVISIORY_'.$key);
putenv('AIVISIORY_ENV=production');
putenv('AIVISIORY_GROQ_PRODUCTION_DISPATCH=ENABLED');
putenv('AIVISIORY_GROQ_CUSTOMER_BILLING=ENABLED');
expectActivation(!Jobs::visible()&&!Google::available());
putenv('AIVISIORY_GOOGLE_SIGNIN_APPROVED=YES');
expectActivation(!Google::available());
putenv('AIVISIORY_GOOGLE_CLIENT_ID=demo.apps.googleusercontent.com');
putenv('AIVISIORY_GOOGLE_CLIENT_SECRET=synthetic');
putenv('AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI=https://app.example.test/aivisiory/oauth/google/login-callback');
putenv('AIVISIORY_PUBLIC_URL=https://other.example.test/aivisiory');
expectActivation(!Google::available());
putenv('AIVISIORY_PUBLIC_URL=https://app.example.test/aivisiory');
expectActivation(Google::available()&&!Jobs::visible());
foreach(['ru','uk','en'] as $locale)foreach(['login','register'] as $mode){
    $html=AccountPage::render($mode,$locale,str_repeat('a',64));
    expectActivation(str_contains($html,'google-login-start')&&str_contains($html,'name="password"'));
}
$session=[];
parse_str(parse_url(Google::begin($session),PHP_URL_QUERY),$params);
expectActivation($params['scope']==='openid email'&&$params['prompt']==='select_account'&&$params['code_challenge_method']==='S256');
expectActivation(AIVisiory\Google\GoogleOAuth::base64url(hash('sha256',Google::consume($session,$params['state']),true))===$params['code_challenge']);
putenv('AIVISIORY_GOOGLE_SIGNIN_APPROVED');
putenv('AIVISIORY_GROQ_JOBS_APPROVED=YES');
expectActivation(!Google::available()&&Jobs::visible()&&!Policy::approved('groq')&&!Policy::approved('google'));
foreach(['GROQ_PRODUCTION_DISPATCH','GROQ_CUSTOMER_BILLING','GROQ_JOBS_APPROVED','ENV','DISPOSABLE_DB','GROQ_TEST_MODE'] as $key){
    $name='AIVISIORY_'.$key;
    $old=getenv($name);
    putenv($name.(in_array($key,['GROQ_TEST_MODE','DISPOSABLE_DB'],true)?'=YES':''));
    expectActivation(!Policy::approved('groq_jobs'));
    putenv($old===false?$name:$name.'='.$old);
}
echo "PASS independent provider decisions, sign-in scopes, PKCE, six forms and queue prerequisites without network\n";
