<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
function check264(bool $ok,string $name):void {if(!$ok)throw new RuntimeException('FAILED: '.$name);}
function reject264(callable $call,string $code):void {try{$call();}catch(RuntimeException $e){check264($e->getMessage()===$code,'wrong rejection '.$code);return;}throw new RuntimeException('NOT_REJECTED: '.$code);}
$checks=0;
$options=Security::sessionOptions(true);
foreach(['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_httponly'=>1,'cookie_secure'=>true,'cookie_samesite'=>'Lax'] as $k=>$v){check264($options[$k]===$v,$k);$checks++;}
check264(Security::sessionOptions(false)['cookie_secure']===false,'http cookie');$checks++;
reject264(fn()=>Security::csrfToken(),'SESSION_REQUIRED');$checks++;
reject264(fn()=>Security::requireCsrf('x'),'CSRF_INVALID');$checks++;
session_start();
$token=Security::csrfToken();check264((bool)preg_match('/^[a-f0-9]{64}$/D',$token),'token entropy format');$checks++;
check264(Security::csrfToken()===$token,'token stable');$checks++;
Security::requireCsrf($token);$checks++;
foreach([null,123,[],strtoupper($token),substr($token,1),str_repeat('0',64)] as $bad){reject264(fn()=>Security::requireCsrf($bad),'CSRF_INVALID');$checks++;}
$now=100000;
$valid=['user_id'=>4,'tenant_id'=>2,'authenticated_at'=>$now-200,'last_seen_at'=>$now-10];
check264(SessionGuard::validate($valid,$now)['user_id']===4,'valid session');$checks++;
foreach([
 ['user_id'=>'4'],['tenant_id'=>0],['authenticated_at'=>$now+1],['last_seen_at'=>$now+1],['last_seen_at'=>$now-201],['last_seen_at'=>$now-1811],['authenticated_at'=>$now-28801],['last_seen_at'=>null]
] as $delta){$session=array_replace($valid,$delta);$error=in_array(array_key_first($delta),['user_id','tenant_id'],true)?'UNAUTHENTICATED':'SESSION_EXPIRED';reject264(fn()=>SessionGuard::validate($session,$now),$error);$checks++;}
foreach(['UNAUTHENTICATED'=>401,'SESSION_EXPIRED'=>401,'FORBIDDEN'=>403,'CSRF_INVALID'=>403,'RANDOM_ERROR'=>500] as $code=>$status){check264(Security::errorCode(new RuntimeException($code))===$status,'error mapping');$checks++;}
check264(Security::requireIdentity($valid)===['user_id'=>4,'tenant_id'=>2],'identity');$checks++;
session_destroy();
echo "PASS: $checks autonomous CSRF/session/status checks (no DB)\n";
