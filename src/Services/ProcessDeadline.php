<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Trusted CLI child process only; never accepts an HTTP-supplied command. */
final class ProcessDeadline {
 public static function run(array $command,int $seconds,string $stdin='',?callable $healthCheck=null):array {
  if($command===[]||$seconds<1||$seconds>3600||strlen($stdin)>2097152)throw new \InvalidArgumentException('INVALID_PROCESS_LIMIT');
  // A supervised Linux worker must own its session. Plain probes stay lightweight.
  $isolated=$healthCheck!==null && PHP_OS_FAMILY==='Linux';
  if($isolated){
   if(!is_executable('/usr/bin/setsid') || !function_exists('posix_kill') || !function_exists('posix_getpgid') || !function_exists('posix_getsid'))
    throw new \RuntimeException('WORKER_NOT_STARTED');
   $command=['/usr/bin/setsid','--',...$command];
  }
  $p=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
  if(!is_resource($p))throw new \RuntimeException('WORKER_NOT_STARTED');
  foreach($pipes as $pipe)stream_set_blocking($pipe,false);
  $group=null;
  $start=hrtime(true);$sent=0;$out='';$err='';$timedOut=false;$termAt=null;$killAt=null;$code=-1;$guardFailed=false;$nextHealth=0.0;
  try{
   while(true){
    $state=proc_get_status($p);$elapsed=(hrtime(true)-$start)/1e9;
    if($isolated && $group===null && $state['running']){
     $pid=$state['pid'];
     if($pid>1 && posix_getpgid($pid)===$pid && posix_getsid($pid)===$pid)$group=$pid;
    }
    foreach([1,2] as $i){$chunk=stream_get_contents($pipes[$i],65536);if(is_string($chunk)){if($i===1)$out.=substr($chunk,0,max(0,65536-strlen($out)));else $err.=substr($chunk,0,max(0,65536-strlen($err)));}}
    if(!$state['running']){$code=$state['exitcode'];break;}
    // Trusted, bounded supervisor probe only; it must not perform unbounded I/O.
    // Do not run a blocking probe while the launcher is still creating its group.
    if($healthCheck!==null&&(!$isolated||$group!==null)&&$termAt===null&&$elapsed>=$nextHealth){
     try{$healthy=$healthCheck($out)===true;}catch(\Throwable $e){$healthy=false;}
     $elapsed=(hrtime(true)-$start)/1e9;$nextHealth=$elapsed+1.0;
     if(!$healthy){
      // A completed child normally closes its PDO; do not turn completion into dependency failure.
      $after=proc_get_status($p);if(!$after['running']){
       // The child may have produced its final output while the bounded probe was running.
       foreach([1,2] as $i){$chunk=stream_get_contents($pipes[$i],65536);if(is_string($chunk)){if($i===1)$out.=substr($chunk,0,max(0,65536-strlen($out)));else $err.=substr($chunk,0,max(0,65536-strlen($err)));}}
       $state=$after;$code=$after['exitcode'];break;
      }
      $guardFailed=true;$termAt=$elapsed;self::signal($p,$group,15);
     }
    }
    if($elapsed>=$seconds&&$termAt===null){$timedOut=true;$termAt=$elapsed;self::signal($p,$group,15);}
    if($termAt!==null&&$elapsed-$termAt>=1&&$killAt===null){$killAt=$elapsed;self::signal($p,$group,9);}
    if($killAt!==null&&$elapsed-$killAt>=3)return ['timed_out'=>$timedOut,'guard_failed'=>$guardFailed,'stop_confirmed'=>false,'exit_code'=>null,'stdout'=>'','stderr'=>'','pid'=>$state['pid']];
    if(isset($pipes[0])){
     if($sent<strlen($stdin)){$n=@fwrite($pipes[0],substr($stdin,$sent,65536));if(is_int($n))$sent+=$n;}
     if($sent>=strlen($stdin)){fclose($pipes[0]);unset($pipes[0]);}
    }
    usleep($isolated && $group===null ? 500 : 10000);
   }
   return ['timed_out'=>$timedOut,'guard_failed'=>$guardFailed,'stop_confirmed'=>self::finishGroup($isolated,$group,$state['pid']),'exit_code'=>$code,'stdout'=>$out,'stderr'=>$err,'pid'=>$state['pid']];
  }finally{
   foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
   // proc_close may block on a living child; never call it on uncertain termination.
   if(!proc_get_status($p)['running'])proc_close($p);
  }
 }

 private static function signal($process,?int $group,int $signal):void {
  if($group===null || !posix_kill(-$group,$signal))proc_terminate($process,$signal);
 }

 // A leader can exit before a blocked helper, including during a health probe.
 private static function finishGroup(bool $isolated,?int $group,int $pid):bool {
  if(!$isolated)return true;
  if($pid<=1)return false;
  if(!posix_kill(-$pid,0))return posix_get_last_error()===3; // Linux ESRCH
  // Never target an unverified group or a reused leader PID.
  if($group!==$pid || posix_getpgid($pid)!==false)return false;
  posix_kill(-$group,9);
  for($i=0;$i<50;$i++){
   usleep(10000);
   if(!posix_kill(-$group,0))return posix_get_last_error()===3;
  }
  return false;
 }
}
