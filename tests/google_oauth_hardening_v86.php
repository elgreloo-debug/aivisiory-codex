<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleOAuth.php';
require_once __DIR__.'/../src/Google/GoogleSignIn.php';
use AIVisiory\Google\GoogleOAuth;
use AIVisiory\Google\GoogleSignIn;
function reject(callable $f):void {try {$f();} catch (RuntimeException $e) {return;} throw new RuntimeException('Expected rejection');}
$verifier=GoogleOAuth::base64url(random_bytes(32));
$s=['google_oauth_pending'=>[str_repeat('a',64)=>['source'=>'GSC','state'=>str_repeat('a',64),'verifier'=>'bad!','tenant'=>1,'user'=>2,'project'=>3,'created'=>time()]]];
reject(function() use (&$s) {GoogleOAuth::consume($s,str_repeat('a',64),1,2);});
if(isset($s['google_oauth_pending']))throw new RuntimeException('OAuth pending not consumed');
$s=['google_oauth_pending'=>[str_repeat('a',64)=>['source'=>'GSC','state'=>str_repeat('a',64),'verifier'=>$verifier,'tenant'=>1,'user'=>2,'project'=>0,'created'=>time()]]];
reject(function() use (&$s) {GoogleOAuth::consume($s,str_repeat('a',64),1,2);});
$s=['google_login_pending'=>['state'=>str_repeat('b',64),'verifier'=>'bad!','created'=>time(),'link_identity'=>null]];
reject(function() use (&$s) {GoogleSignIn::consumePending($s,str_repeat('b',64));});
if(isset($s['google_login_pending']))throw new RuntimeException('Sign-in pending not consumed');
$s=['google_login_pending'=>['state'=>str_repeat('b',64),'verifier'=>$verifier,'created'=>time(),'link_identity'=>['tenant_id'=>'1','user_id'=>2]]];
reject(function() use (&$s) {GoogleSignIn::consumePending($s,str_repeat('b',64));});
$s=['google_login_pending'=>['state'=>str_repeat('b',64),'verifier'=>$verifier,'created'=>time(),'link_identity'=>null]];
if(GoogleSignIn::consumePending($s,str_repeat('b',64))['verifier']!==$verifier)throw new RuntimeException('Valid pending failed');
$source=file_get_contents(__DIR__.'/../src/Google/GoogleOAuth.php');
echo "Google OAuth v86 checks passed\n";
