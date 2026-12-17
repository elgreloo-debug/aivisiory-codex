<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
use AIVisiory\Security\Security;
if(PHP_SAPI!=='cli')exit(77);
error_reporting(E_ALL);
$dir=sys_get_temp_dir()."/session-options-".bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException("SESSION_DIR");
session_save_path($dir);
try{
set_error_handler(static function(int $level,string $message):never {throw new ErrorException($message,0,$level);});
foreach([true,false] as $https){
 $opts=Security::sessionOptions($https);
 foreach(['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_httponly'=>1,'cookie_secure'=>$https,'cookie_samesite'=>'Lax'] as $k=>$v){
  if(($opts[$k]??null)!==$v)throw new LogicException($k);
 }
 if(PHP_VERSION_ID>=80400&&array_intersect(['sid_length','sid_bits_per_character'],array_keys($opts)))throw new LogicException('DEPRECATED_SESSION_OPTION');
 if(PHP_VERSION_ID<80400&&($opts['sid_length']!==48||$opts['sid_bits_per_character']!==6))throw new LogicException('LEGACY_FORMAT');
 if(!session_start($opts))throw new RuntimeException('SESSION_START');
 Security::requireCsrf(Security::csrfToken());
 session_destroy();
}
}finally{
 restore_error_handler();
 if(session_status()===PHP_SESSION_ACTIVE)session_destroy();
 rmdir($dir);
}
echo "PASS clean session start, cookie options and CSRF\n";
