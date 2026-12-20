<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleOAuth.php';
use AIVisiory\Google\GoogleOAuth;
function check(bool $b,string $msg):void{if(!$b)throw new RuntimeException($msg);}
putenv('AIVISIORY_TOKEN_ENCRYPTION_KEY='.base64_encode(random_bytes(32)));
$a=GoogleOAuth::encrypt('test-sensitive-token');check($a!=='test-sensitive-token','plaintext');check(GoogleOAuth::decrypt($a)==='test-sensitive-token','decrypt');
try{GoogleOAuth::decrypt(substr($a,0,-3).'abc');throw new RuntimeException('tamper accepted');}catch(RuntimeException $e){check($e->getMessage()==='DECRYPT_FAILED','tamper failure');}
putenv('AIVISIORY_GOOGLE_CLIENT_ID=test-id');putenv('AIVISIORY_GOOGLE_CLIENT_SECRET=test-secret');putenv('AIVISIORY_GOOGLE_REDIRECT_URI=https://aivisiory.com/google_callback.php');
$s=[];$url=GoogleOAuth::prepareAuthorization($s,3,5,7,'GSC');check(str_contains($url,'code_challenge_method=S256'),'pkce');check(str_contains($url,'webmasters.readonly'),'gsc scope');check(!str_contains($url,'analytics.readonly'),'no GA4 scope for GSC');
parse_str(parse_url($url,PHP_URL_QUERY),$gsc);
check($gsc['prompt']==='select_account consent' && $gsc['access_type']==='offline','GSC account selection and consent');
$p=current($s['google_oauth_pending']);check(GoogleOAuth::consume($s,$p['state'],3,5)['project']===7,'valid state');check(!isset($s['google_oauth_pending']),'one time');
try{GoogleOAuth::consume($s,$p['state'],3,5);throw new RuntimeException('replay accepted');}catch(RuntimeException $e){check($e->getMessage()==='OAUTH_STATE_INVALID','replay');}
GoogleOAuth::prepareAuthorization($s,3,5,7,'GSC');$p=current($s['google_oauth_pending']);try{GoogleOAuth::consume($s,$p['state'],3,6);throw new RuntimeException('cross user accepted');}catch(RuntimeException $e){check($e->getMessage()==='OAUTH_STATE_INVALID','user isolation');}
GoogleOAuth::prepareAuthorization($s,3,5,7,'GSC');$p=current($s['google_oauth_pending']);try{GoogleOAuth::consume($s,$p['state'],4,5);throw new RuntimeException('cross tenant accepted');}catch(RuntimeException $e){check($e->getMessage()==='OAUTH_STATE_INVALID','tenant isolation');}
GoogleOAuth::prepareAuthorization($s,3,5,7,'GSC');$s['google_oauth_pending'][array_key_first($s['google_oauth_pending'])]['created']=time()-700;try{GoogleOAuth::consume($s,array_key_first($s['google_oauth_pending']),3,5);throw new RuntimeException('expired accepted');}catch(RuntimeException $e){check($e->getMessage()==='OAUTH_STATE_INVALID','expired state');}
try{GoogleOAuth::request('https://evil.example/api');throw new RuntimeException('external host accepted');}catch(RuntimeException $e){check($e->getMessage()==='GOOGLE_ENDPOINT_INVALID','host allowlist');}
echo "google_oauth_v62 OK\n";

// Production entry remains disabled; pure PKCE preparation is not live approval.
try{GoogleOAuth::begin($s,3,5,7);throw new RuntimeException('UNAPPROVED_OAUTH_STARTED');}catch(RuntimeException $e){check($e->getMessage()==='EXTERNAL_INTEGRATION_NOT_APPROVED','production OAuth fail-closed');}
$uri='https://stage.example/aivisiory/oauth/google/callback';
putenv("AIVISIORY_GOOGLE_REDIRECT_URI=$uri");
$url=GoogleOAuth::prepareAuthorization($s,3,5,7,'GA4','uk');
parse_str(parse_url($url,PHP_URL_QUERY),$params);
check($params['prompt']==='select_account consent' && $params['access_type']==='offline','GA4 account selection and consent');
check($params['redirect_uri']===$uri && GoogleOAuth::consume($s,$params['state'],3,5)['lang']==='uk','clean callback and language');
foreach ([$uri.'?next=1',$uri.'#fragment',str_replace('https:','http:',$uri),str_replace('stage','user@stage',$uri)] as $bad){
    putenv("AIVISIORY_GOOGLE_REDIRECT_URI=$bad");
    try { GoogleOAuth::config();throw new LogicException('bad redirect accepted'); }
    catch (RuntimeException $e){check($e->getMessage()==='GOOGLE_CONFIG_REQUIRED','bad callback');}
}
echo "PASS clean callback and four invalid callback settings\n";
