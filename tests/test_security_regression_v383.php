<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SafeUrlPolicy.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SafeUrlPolicy;
function check(bool $ok,string $msg):void {if(!$ok)throw new RuntimeException($msg);}
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
foreach ([42,[],str_repeat('f',63),'NOT_A_TOKEN'] as $bad) {
 $_SESSION['csrf']=$bad;
 $token=Security::csrfToken();
 check((bool)preg_match('/^[a-f0-9]{64}$/D',$token),'bad session token not repaired');
 check(Security::csrfToken()===$token,'token unstable');
 foreach ([$bad,'',null] as $attempt) {
  try {Security::requireCsrf($attempt);throw new RuntimeException('accepted invalid CSRF');}
  catch (RuntimeException $e) {check($e->getMessage()==='CSRF_INVALID','unexpected csrf exception');}
 }
 Security::requireCsrf($token);
}
foreach (['https://example.com..','http://example.com.../x','https://example.com@localhost/','http://127.0.0.1/','http://example.com:8080/','https://example.com/#fragment'] as $url) {
 try {SafeUrlPolicy::parse($url);throw new RuntimeException('accepted unsafe URL: '.$url);}
 catch (InvalidArgumentException $e) {}
}
check(SafeUrlPolicy::parse('https://example.com./page')['host']==='example.com','valid terminal dot');
check(SafeUrlPolicy::parse('https://example.com/path')['host']==='example.com','normal URL');
echo "PASS security regression v383\n";
