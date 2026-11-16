<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/HttpWallDeadline.php';
use AIVisiory\Http\HttpWallDeadline as D;
function watch(array $argv):int {
$file=null;$path=$argv[1]??'';$owned=false;
try{
 if(count($argv)!==2||!preg_match('~^/run/aivisiory-http-deadlines/request-[a-f0-9]{24}\.json$~D',$path)||is_link($path)||!is_file($path)||(fileperms($path)&0777)!==0600||fileowner($path)!==posix_geteuid())return 2;
 $file=fopen($path,'r+b');if(!$file||!flock($file,LOCK_SH))return 2;
 $m=D::read($file);$parent=posix_getppid();
 if(($m['pid']??null)!==$parent||$parent<2||($m['start_ticks']??null)!==D::ticks($parent)||($m['state']??null)!=='ACTIVE'||!is_int($m['expires_ns']??null)||!posix_kill($parent,0))return 2;
 if($m['expires_ns']<=hrtime(true)||$m['expires_ns']-hrtime(true)>300000000000||!is_array($m['connections']??null)||!array_is_list($m['connections'])||count($m['connections'])>32)return 2;
 foreach($m['connections'] as $id)if(!is_int($id)||$id<1)return 2;
 $trustedTicks=$m['start_ticks'];$owned=true;flock($file,LOCK_UN);stream_set_blocking(STDIN,false);echo "READY\n";flush();
 while(hrtime(true)<$m['expires_ns']){
  fread(STDIN,1);if(feof(STDIN))return 0;
  if(posix_getppid()!==$parent)return 0;usleep(10000);
 }
 // Both completion and expiry take this lock: never kill a worker after it starts another request.
 if(!flock($file,LOCK_EX))return 2;$m=D::read($file);
 if($m['state']==='ACTIVE'&&posix_getppid()===$parent&&D::ticks($parent)===$m['start_ticks']){
  if(!posix_kill($parent,9))return 3;
  // Cancel only connections registered by that request; no statement or transaction retry.
  try{
   $dsn=(string)getenv('AIVISIORY_DSN');if(!str_starts_with($dsn,'mysql:'))return 3;
   $db=new PDO($dsn,getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_TIMEOUT=>1,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
   $until=hrtime(true)+2000000000;
   foreach($m['connections'] as $id){if(hrtime(true)>$until)break;if(!is_int($id)||$id<1)continue;try{$db->exec('KILL CONNECTION '.$id);}catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1094)break;}}
  }catch(Throwable $ignored){}
 }
}catch(Throwable $ignored){
 // After identity verification,control corruption must not leave a stuck request running.
 if($owned&&isset($parent,$trustedTicks)&&posix_getppid()===$parent){try{if(D::ticks($parent)===$trustedTicks)posix_kill($parent,9);}catch(Throwable $again){}}
 return 2;
}
finally{if(is_resource($file)){flock($file,LOCK_UN);fclose($file);}if($owned&&is_file($path))@unlink($path);}

return 0;
}
exit(watch($argv));
