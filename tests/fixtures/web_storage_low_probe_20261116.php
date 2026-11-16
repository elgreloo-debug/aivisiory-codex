<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_WEB_TMPFS_DRILL')!=='YES')exit(77);
if((int)disk_total_space('/tmp')!==134217728||!preg_match('~^tmpfs /tmp tmpfs [^\n]*noexec~m',(string)file_get_contents('/proc/mounts')))exit(77);
if($argc!==2||!in_array($argv[1],['bytes','inodes'],true)||!stream_set_blocking(STDIN,false))exit(2);
require_once __DIR__.'/../../src/Operations/WebTemporaryStorageHealth.php';
use AIVisiory\Operations\WebTemporaryStorageHealth as H;
$before=H::inspect();if($before['state']!=='OK')exit(2);
$dir='/tmp/aivisiory-storage-low-'.bin2hex(random_bytes(8));if(!mkdir($dir,0700))throw new RuntimeException('OWN_DIRECTORY_CREATE_FAILED');
$count=0;$written=0;$handle=null;$release=null;
try{
 if($argv[1]==='bytes'){
  $handle=fopen($dir.'/data','x+b');if(!$handle)throw new RuntimeException('OWN_FILE_CREATE_FAILED');
  $target=$before['free_bytes']-12582912;$chunk=str_repeat('x',65536);
  while($written<$target){$part=substr($chunk,0,min(65536,$target-$written));$n=fwrite($handle,$part);if($n===false||$n===0)throw new RuntimeException('OWN_WRITE_FAILED');$written+=$n;}
  fflush($handle);
 }else{
  $target=min(16384,$before['free_inodes']-32);
  while($count<$target){$file=fopen($dir.'/'.$count,'x');if(!$file)throw new RuntimeException('OWN_INODE_CREATE_FAILED');fclose($file);$count++;}
 }
 $low=H::inspect();echo json_encode(['stage'=>'LOW','mode'=>$argv[1],'sample'=>$low]).PHP_EOL;flush();
 $deadline=hrtime(true)+20000000000;
 while(true){if(fgets(STDIN)!==false){$release='STDIN';break;}if(feof(STDIN)){$release='EOF';break;}if(hrtime(true)>=$deadline){$release='DEADLINE';break;}usleep(10000);}
}finally{
 if(is_resource($handle))fclose($handle);
 if($argv[1]==='bytes'&&file_exists($dir.'/data'))unlink($dir.'/data');
 for($i=0;$i<$count;$i++)if(!unlink($dir.'/'.$i))throw new RuntimeException('OWN_FILE_CLEANUP_FAILED');
 if(!rmdir($dir))throw new RuntimeException('OWN_DIRECTORY_CLEANUP_FAILED');
}
echo json_encode(['own_directory_removed'=>!file_exists($dir),'release_reason'=>$release,'files_created'=>$count,'bytes_written'=>$written,'recovered'=>H::inspect()]).PHP_EOL;
