<?php
declare(strict_types=1);
// Trusted isolated CLI probe only. Refuse ordinary disks before creating any file.
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_WEB_TMPFS_DRILL')!=='YES')exit(77);
$total=(int)disk_total_space('/tmp');$mounts=(string)file_get_contents('/proc/mounts');
if($total!==134217728||!preg_match('~^tmpfs /tmp tmpfs [^\n]*noexec~m',$mounts))exit(77);
$before=(int)disk_free_space('/tmp');$path='/tmp/aivisiory-tmpfs-fill-'.bin2hex(random_bytes(8));$handle=fopen($path,'x+b');if(!$handle)throw new RuntimeException('OWN_PROBE_CREATE_FAILED');
$written=0;$stopped=false;$full=null;$memory=null;
try{
 $chunk=str_repeat('x',65536);
 while($written<134217728+65536){$count=@fwrite($handle,$chunk);if($count===false||$count===0){$stopped=true;break;}$written+=$count;}
 fflush($handle);clearstatcache();$full=(int)disk_free_space('/tmp');$memory=(int)file_get_contents('/sys/fs/cgroup/memory.current');
}finally{fclose($handle);if(!unlink($path))throw new RuntimeException('OWN_PROBE_CLEANUP_FAILED');}
clearstatcache();$after=(int)disk_free_space('/tmp');
echo json_encode(['total_bytes'=>$total,'free_before_bytes'=>$before,'written_bytes'=>$written,'write_stopped'=>$stopped,'free_full_bytes'=>$full,'free_after_bytes'=>$after,'cgroup_memory_during_fill_bytes'=>$memory,'own_file_removed'=>!file_exists($path),'scope'=>'Own one-file128MiB tmpfs allocation and cleanup,not application ENOSPC handling or host disk quota']).PHP_EOL;
