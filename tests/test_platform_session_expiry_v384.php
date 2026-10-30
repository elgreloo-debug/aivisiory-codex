<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/PlatformAuth.php';
use AIVisiory\Platform\PlatformAuth;
$now=time();
$base=['platform_2fa'=>true,'platform_admin_id'=>12,'platform_role'=>'operator','platform_authenticated_at'=>$now];
if(PlatformAuth::requireSession($base)['id']!==12)throw new RuntimeException('VALID_SESSION_REJECTED');
foreach ([$now+1,$now+3600,$now-3600,$now-7200,0,''.$now,[],null] as $bad) {
 $session=$base;$session['platform_authenticated_at']=$bad;
 try{PlatformAuth::requireSession($session);throw new RuntimeException('BAD_SESSION_ACCEPTED');}
 catch(RuntimeException $e){if($e->getMessage()!=='PLATFORM_UNAUTHENTICATED')throw $e;}
}
foreach (['platform_2fa'=>1,'platform_admin_id'=>'12','platform_role'=>'guest'] as $key=>$bad) {
 $session=$base;$session[$key]=$bad;
 try{PlatformAuth::requireSession($session);throw new RuntimeException('BAD_IDENTITY_ACCEPTED');}
 catch(RuntimeException $e){if($e->getMessage()!=='PLATFORM_UNAUTHENTICATED')throw $e;}
}
echo "platform session expiry v384 OK\n";
