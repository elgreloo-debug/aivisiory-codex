<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Account/AnonymousSessionCleanup.php';
use AIVisiory\Account\AnonymousSessionCleanup as C;
use AIVisiory\Security\Security as S;
$dir=sys_get_temp_dir().'/own-anonymous-session-'.bin2hex(random_bytes(8));mkdir($dir,0700);session_save_path($dir);$n=0;
function ac(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('ANONYMOUS_CLEANUP_TEST_'.$n);$n++;}
try{
 foreach([[],['user_id'=>1,'tenant_id'=>1],['locale'=>'ru']] as $extra){
  session_id('own'.bin2hex(random_bytes(12)));session_start();$token=S::csrfToken();$_SESSION+=$extra;session_write_close();$id=session_id();$file=$dir.'/sess_'.$id;ac(is_file($file));session_start();
  try{C::discard('wrong');throw new LogicException('accepted wrong token');}catch(RuntimeException $e){ac(in_array($e->getMessage(),['CSRF_INVALID','ANONYMOUS_SESSION_REQUIRED'],true));}
  ac(session_status()===PHP_SESSION_ACTIVE&&is_file($file));
  if($extra){try{C::discard($token);throw new LogicException('deleted nonanonymous');}catch(RuntimeException $e){ac($e->getMessage()==='ANONYMOUS_SESSION_REQUIRED');}ac($_SESSION==array_merge(['csrf'=>$token],$extra));session_abort();unlink($file);}
  else{C::discard($token);clearstatcache(true,$file);ac(!is_file($file)&&session_status()!==PHP_SESSION_ACTIVE&&$_SESSION===[]);}
 }
 echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
}finally{if(session_status()===PHP_SESSION_ACTIVE)session_abort();foreach(glob($dir.'/sess_*')?:[] as $file)unlink($file);rmdir($dir);}
