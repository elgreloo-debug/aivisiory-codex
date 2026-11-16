<?php
declare(strict_types=1);
// Trusted isolated CLI probe only. Refuse ordinary disks before creating any file.
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_WEB_TMPFS_DRILL')!=='YES')exit(77);
$total=(int)disk_total_space('/tmp');$mounts=(string)file_get_contents('/proc/mounts');
if($total!==134217728||!preg_match('~^tmpfs /tmp tmpfs [^\n]*noexec~m',$mounts))exit(77);
$hold=false;$holdSeconds=20;$releaseReason=null;
if($argc===2&&preg_match('/^--hold-full(?:=([1-9]|1[0-9]|20))?$/D',$argv[1],$match)){$hold=true;$holdSeconds=isset($match[1])?(int)$match[1]:20;}
elseif($argc!==1)exit(2);
// PHP stream timeouts do not apply to Docker's STDIO pipe. Bound the hold explicitly.
if($hold&&!stream_set_blocking(STDIN,false))exit(2);
$before=(int)disk_free_space('/tmp');$path='/tmp/aivisiory-tmpfs-fill-'.bin2hex(random_bytes(8));$handle=fopen($path,'x+b');if(!$handle)throw new RuntimeException('OWN_PROBE_CREATE_FAILED');
$written=0;$stopped=false;$full=null;$memory=null;
try{
 $chunk=str_repeat('x',65536);
 while($written<134217728+65536){$count=@fwrite($handle,$chunk);if($count===false||$count===0){$stopped=true;break;}$written+=$count;}
 fflush($handle);clearstatcache();$full=(int)disk_free_space('/tmp');$memory=(int)file_get_contents('/sys/fs/cgroup/memory.current');
 if($hold){
  echo json_encode(['stage'=>'FULL','total_bytes'=>$total,'written_bytes'=>$written,'free_full_bytes'=>$full]).PHP_EOL;flush();
  $deadline=hrtime(true)+$holdSeconds*1000000000;
  while(true){
   if(fgets(STDIN)!==false){$releaseReason='STDIN';break;}
   if(feof(STDIN)){$releaseReason='EOF';break;}
   if(hrtime(true)>=$deadline){$releaseReason='DEADLINE';break;}
   usleep(10000);
  }
 }
}finally{fclose($handle);if(!unlink($path))throw new RuntimeException('OWN_PROBE_CLEANUP_FAILED');}
clearstatcache();$after=(int)disk_free_space('/tmp');
echo json_encode(['total_bytes'=>$total,'free_before_bytes'=>$before,'written_bytes'=>$written,'write_stopped'=>$stopped,'free_full_bytes'=>$full,'free_after_bytes'=>$after,'cgroup_memory_during_fill_bytes'=>$memory,'own_file_removed'=>!file_exists($path),'hold_release_reason'=>$releaseReason,'scope'=>'Own one-file128MiB tmpfs allocation and cleanup,not application ENOSPC handling or host disk quota']).PHP_EOL;
