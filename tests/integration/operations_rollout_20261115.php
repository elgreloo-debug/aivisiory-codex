<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Operations/LocalSchedule.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$dir=__DIR__.'/../../.local/rollout-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);$dir=realpath($dir);$n=0;$proc=null;
function roCheck(bool $v):void{global $n;if(!$v)throw new RuntimeException('ROLLOUT_CHECK_FAILED');$n++;}
function roHealth(string $file):array{$lines=[];exec('php scripts/operations_health.php '.escapeshellarg($file).' 2>&1',$lines,$code);return [$code,implode("\n",$lines)];}
$config=['version'=>1,'state_file'=>$dir.'/state.json','alert_directory'=>$dir.'/alerts','tasks'=>[['id'=>'health','interval_seconds'=>60,'enabled'=>true]]];$file=$dir.'/config.json';file_put_contents($file,json_encode($config));chmod($file,0600);
function roState(string $path,string $state,int $at,bool $attention=false):void{file_put_contents($path,json_encode(['version'=>1,'tasks'=>['health'=>['state'=>$state,'completed_at'=>$at,'result'=>['requires_attention'=>$attention]]]]));chmod($path,0600);}
try{
 roCheck(roHealth($file)===[1,'OPERATIONS_NOT_READY']);
 file_put_contents($config['state_file'],'{invalid');chmod($config['state_file'],0600);roCheck(roHealth($file)===[1,'OPERATIONS_NOT_READY']);
 roState($config['state_file'],'SUCCEEDED',time());roCheck(roHealth($file)===[0,'OPERATIONS_READY']);
 foreach([['FAILED',time(),false],['SUCCEEDED',time()-180,false],['SUCCEEDED',time()+60,false],['SUCCEEDED',time(),true]] as [$state,$at,$attention]){roState($config['state_file'],$state,$at,$attention);roCheck(roHealth($file)===[1,'OPERATIONS_NOT_READY']);}
 roState($config['state_file'],'SUCCEEDED',time());$old=getenv('AIVISIORY_DSN');putenv('AIVISIORY_DSN='.preg_replace('/port=\d+/','port=1',$old));try{roCheck(roHealth($file)===[1,'OPERATIONS_NOT_READY']);}finally{putenv('AIVISIORY_DSN='.$old);}
 foreach(['RUNNING','NEEDS_REVIEW'] as $state){roState($config['state_file'],$state,time());$p=proc_open(['php','scripts/operations_quiesce.php',$file],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$text=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);roCheck(proc_close($p)===2&&$text===''&&trim($error)==='SCHEDULE_NOT_QUIESCED');}
 roState($config['state_file'],'SUCCEEDED',time());$proc=proc_open(['php','scripts/operations_quiesce.php',$file],[1=>['pipe','w'],2=>['pipe','w']],$pipes);stream_set_timeout($pipes[1],3);roCheck(trim((string)fgets($pipes[1]))==='SCHEDULE_QUIESCED');
 $result=AIVisiory\Operations\LocalSchedule::tick($config['state_file'],$config['tasks'],static function(){throw new RuntimeException('MUST_NOT_RUN');},time());roCheck($result['state']==='BUSY');
 proc_terminate($proc);fclose($pipes[1]);fclose($pipes[2]);proc_close($proc);$proc=null;
 roCheck(roHealth($file)===[0,'OPERATIONS_READY']);echo "PASS $n rollout lock/readiness checks\n";
}finally{
 if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
 foreach(glob($dir.'/*')?:[] as $p)if(is_file($p))unlink($p);rmdir($dir);
}
