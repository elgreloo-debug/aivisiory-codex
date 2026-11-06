<?php
declare(strict_types=1);
$dir=sys_get_temp_dir().'/stream-config-'.bin2hex(random_bytes(8));mkdir($dir,0700);$n=0;
try{
 foreach(['legacy','stream-v1','untrusted_command'] as $format){$path=$dir.'/config.json';file_put_contents($path,json_encode(['version'=>1,'state_file'=>$dir.'/state.json','tasks'=>[['id'=>'backup','enabled'=>false,'interval_seconds'=>3600]],'backup_format'=>$format]));chmod($path,0600);$p=proc_open(['php','-d','zend.exception_ignore_args=1','scripts/operations_schedule.php','--config='.$path,'--check'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);$n++;
  if($format==='untrusted_command'?($code!==2||trim($error)!=='INVALID_BACKUP_FORMAT'):($code!==0||!str_contains($out,'SCHEDULE_CONFIG_PARSED')))throw new RuntimeException('format allowlist '.$format);
 }
 if(is_file($dir.'/state.json'))throw new RuntimeException('check unexpectedly activated schedule');$n++;echo json_encode(['status'=>'PASS','assertions'=>$n])."\n";
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
