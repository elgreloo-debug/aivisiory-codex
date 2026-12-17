<?php
declare(strict_types=1);
namespace AIVisiory\Http;
require_once __DIR__.'/../Operations/PrivateOperationsPath.php';
require_once __DIR__.'/../Security.php';
/** Linux Apache request watchdog. Server-owned policy; no HTTP-supplied command or PID. */
final class HttpWallDeadline {
 public const DIRECTORY='/run/aivisiory-http-deadlines';
 private static ?self $active=null;
 private mixed $file=null,$process=null;private array $pipes=[];private string $path='';private string $reserve='';private bool $finished=false,$owned=false;
 public static function ticks(int $pid):string {
  $stat=@file_get_contents('/proc/'.$pid.'/stat');
  if(!is_string($stat)||($end=strrpos($stat,') '))===false)throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  $parts=explode(' ',substr($stat,$end+2));$ticks=$parts[19]??'';
  if(!ctype_digit($ticks))throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');return $ticks;
 }
 public static function read(mixed $file):array {
  rewind($file);$raw=stream_get_contents($file,4097);if(!is_string($raw)||strlen($raw)>4096)throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  $m=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($m))throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');return $m;
 }
 private static function write(mixed $file,array $m):void {
  $raw=json_encode($m,JSON_THROW_ON_ERROR);rewind($file);
  if(strlen($raw)>4096||!ftruncate($file,0)||fwrite($file,$raw)!==strlen($raw)||!fflush($file))throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
 }
 public static function beginForRequest():?self {
  if(PHP_SAPI==='cli')return null;
  $flag=getenv('AIVISIORY_HTTP_DEADLINE_ENABLED');if($flag===false||$flag===''||$flag==='NO')return null;
  try{
   if($flag!=='YES'||getenv('AIVISIORY_PILOT_LIMITS')!=='YES')throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
   if(self::$active!==null)return self::$active;
   $raw=getenv('AIVISIORY_HTTP_DEADLINE_SECONDS');if($raw===false||$raw==='')$raw='30';if(!preg_match('/^[1-9][0-9]{0,2}$/D',$raw)||(int)$raw<2||(int)$raw>300)throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
   $g=new self();$g->start((int)$raw);self::$active=$g;
   register_shutdown_function(static function()use($g):void{$g->reserve='';try{while(ob_get_level()>0)@ob_end_flush();@flush();}finally{$g->finish();}});
   return $g;
  }catch(\Throwable $e){if(isset($g))$g->finish();\AIVisiory\Security\Security::headers();http_response_code(503);header('Content-Type: application/json');header('Cache-Control: no-store');echo '{"error":"SERVICE_UNAVAILABLE"}';exit;}
 }
 private function start(int $seconds):void {
  $started=hrtime(true);
  if(PHP_INT_SIZE<8||!function_exists('posix_geteuid')||!function_exists('posix_kill')||!function_exists('proc_open'))throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  \AIVisiory\Operations\PrivateOperationsPath::directory(self::DIRECTORY);
  if(fileowner(self::DIRECTORY)!==posix_geteuid())throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  $this->reserve=str_repeat('x',65536);$this->path=self::DIRECTORY.'/request-'.bin2hex(random_bytes(12)).'.json';
  $this->file=@fopen($this->path,'x+b');if(!$this->file)throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');$this->owned=true;chmod($this->path,0600);
  self::write($this->file,['pid'=>getmypid(),'start_ticks'=>self::ticks(getmypid()),'expires_ns'=>$started+$seconds*1000000000,'state'=>'ACTIVE','connections'=>[]]);
  $env=['PATH'=>'/usr/local/bin:/usr/bin:/bin'];foreach(['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD'] as $key){$v=getenv($key);if($v!==false)$env[$key]=$v;}
  $binary='/usr/local/bin/php';
  // Only an isolated Apache test bootstrap may supply the local CLI path.
  if(defined('AIVISIORY_TEST_WATCHDOG_CLI')&&getenv('AIVISIORY_ENV')==='test'&&getenv('AIVISIORY_DISPOSABLE_DB')==='YES'){
   $binary=constant('AIVISIORY_TEST_WATCHDOG_CLI');
   if(!is_string($binary)||!str_starts_with($binary,'/')||realpath($binary)!==$binary||
      !is_file($binary)||!is_executable($binary)||(fileperms($binary)&0022)!==0)
    throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  }
  $command=[$binary,'-d','memory_limit=16M','-d','mysqlnd.net_read_timeout=1','-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1',__DIR__.'/http_deadline_watchdog.php',$this->path];
  $this->process=@proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$this->pipes,null,$env,['bypass_shell'=>true]);
  if(!is_resource($this->process))throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  stream_set_blocking($this->pipes[1],false);$out='';$until=hrtime(true)+1000000000;
  do{$out.=stream_get_contents($this->pipes[1],32);if($out==="READY\n")return;if(strlen($out)>32||!proc_get_status($this->process)['running'])break;usleep(10000);}while(hrtime(true)<$until);
  throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
 }
 public static function trackConnection(\PDO $db):void {
  $g=self::$active;if($g===null)return;
  $id=(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn();if($id<1)throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  if(!flock($g->file,LOCK_EX))throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');
  try{$m=self::read($g->file);if($m['state']!=='ACTIVE')throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');$ids=array_unique([...$m['connections'],$id]);if(count($ids)>32)throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');$m['connections']=array_values($ids);self::write($g->file,$m);}finally{flock($g->file,LOCK_UN);}
 }
 public function finish():void {
  if($this->finished)return;$this->finished=true;
  try{if(is_resource($this->file)){if(!flock($this->file,LOCK_EX))throw new \RuntimeException('HTTP_DEADLINE_UNAVAILABLE');try{$m=self::read($this->file);$m['state']='DONE';self::write($this->file,$m);}finally{flock($this->file,LOCK_UN);}}}catch(\Throwable $ignored){}
  foreach($this->pipes as $pipe)if(is_resource($pipe))fclose($pipe);$this->pipes=[];
  if(is_resource($this->process)){
   $until=hrtime(true)+500000000;while(proc_get_status($this->process)['running']&&hrtime(true)<$until)usleep(10000);
   if(proc_get_status($this->process)['running'])proc_terminate($this->process,9);
   $until=hrtime(true)+1000000000;while(proc_get_status($this->process)['running']&&hrtime(true)<$until)usleep(10000);
   if(proc_get_status($this->process)['running']){error_log('HTTP_DEADLINE_WATCHDOG_STOP_UNCONFIRMED');posix_kill(getmypid(),9);exit;}
   proc_close($this->process);
  }
  if(is_resource($this->file))fclose($this->file);if($this->owned&&$this->path!==''&&is_file($this->path))@unlink($this->path);self::$active=null;
 }
}
