<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleSignIn.php';
use AIVisiory\Google\GoogleSignIn;
// Validates one-time state, binding to authenticated identity and rejection of replay.
$session=['google_login_pending'=>['state'=>str_repeat('a',64),'verifier'=>str_repeat('v',43),'created'=>time(),'link_identity'=>['user_id'=>12,'tenant_id'=>7]]];
$r=GoogleSignIn::consumePending($session,str_repeat('a',64));if(($r['link_identity']['user_id']??null)!==12||isset($session['google_login_pending']))throw new RuntimeException('State binding failed');
try{GoogleSignIn::consumePending($session,str_repeat('a',64));throw new RuntimeException('Replay accepted');}catch(RuntimeException $e){if($e->getMessage()!=='GOOGLE_LOGIN_STATE_INVALID')throw $e;}
$src=file_get_contents(__DIR__.'/../public/google_link_start.php');if(!str_contains($src,'Auth::verify')||!str_contains($src,'SessionGuard::validate'))throw new RuntimeException('Missing reauth');
$callback=file_get_contents(__DIR__.'/../public/google_login_callback.php');if(!str_contains($callback,'LINK_SESSION_CHANGED'))throw new RuntimeException('Missing session binding');
echo "google_link_v65 OK\n";
