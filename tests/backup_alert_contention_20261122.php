<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/LocalSchedule.php';
require_once __DIR__.'/../src/Services/ProcessDeadline.php';
use AIVisiory\Operations\{BackupAlert as Alert,LocalSchedule as Schedule};
use AIVisiory\Services\ProcessDeadline;
if(($argv[1]??'')==='--record'){
 try{Alert::record($argv[2],['state'=>'FAILED','error'=>'SYNTHETIC_PRIVATE_REASON']);echo json_encode(['unexpected'=>'written']);}
 catch(RuntimeException $e){echo json_encode(['error'=>$e->getMessage()]);}
 exit;
}
$dir=sys_get_temp_dir().'/backup-contention-'.bin2hex(random_bytes(8));mkdir($dir,0700);$held=null;$n=0;
function contentionCheck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
try{
 Alert::record($dir,['state'=>'SUCCEEDED']);
 $state=file_get_contents($dir.'/backup-alert-state.json');$log=file_get_contents($dir.'/backup-alerts.jsonl');
 $held=fopen($dir.'/backup-alert.lock','c');if(!$held||!flock($held,LOCK_EX|LOCK_NB))throw new RuntimeException('TEST_LOCK_UNAVAILABLE');
 for($i=0;$i<2;$i++){
  $r=ProcessDeadline::run([PHP_BINARY,__FILE__,'--record',$dir],2);
  contentionCheck(!$r['timed_out']&&$r['stop_confirmed']&&$r['exit_code']===0,'contended notification must fail without waiting for worker deadline');
  contentionCheck(json_decode($r['stdout'],true)===['error'=>'LOCAL_ALERT_WRITE_FAILED'],'stable sanitized contention error');
 }
 contentionCheck(file_get_contents($dir.'/backup-alert-state.json')===$state&&file_get_contents($dir.'/backup-alerts.jsonl')===$log,'contention preserves prior signal and log');
 $tasks=[['id'=>'backup','interval_seconds'=>60,'enabled'=>true]];
 $r=Schedule::tick($dir.'/schedule.json',$tasks,static fn()=>['verified'=>true],100,static fn($id,$entry)=>Alert::record($dir,$entry));
 $s=json_decode(file_get_contents($dir.'/schedule.json'),true);
 contentionCheck($r['state']==='ATTENTION'&&$s['tasks']['backup']['state']==='SUCCEEDED','notification contention does not invalidate completed task');
 contentionCheck(($s['tasks']['backup']['notification']['error']??null)==='LOCAL_ALERT_WRITE_FAILED','scheduler exposes notification failure');
 flock($held,LOCK_UN);fclose($held);$held=null;
 $failed=Alert::record($dir,['state'=>'FAILED','error'=>'SYNTHETIC_PRIVATE_REASON']);contentionCheck($failed['emitted']&&$failed['requires_attention'],'same alert succeeds after release');
 contentionCheck(!Alert::record($dir,['state'=>'FAILED','error'=>'SYNTHETIC_PRIVATE_REASON'])['emitted'],'repeated signal deduplicated');
 $recovered=Alert::record($dir,['state'=>'SUCCEEDED']);contentionCheck($recovered['type']==='BACKUP_RECOVERED','recovery still emitted');
 contentionCheck(!str_contains(file_get_contents($dir.'/backup-alerts.jsonl'),'SYNTHETIC_PRIVATE_REASON'),'error details remain redacted');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Real separate PHP process/file-lock contention;state preservation,local scheduler notification failure,release/recovery;backup execution callback synthetic,no actual archives or DB']).PHP_EOL;
}finally{
 if(is_resource($held)){flock($held,LOCK_UN);fclose($held);}
 foreach(glob($dir.'/*')?:[] as $path)unlink($path);rmdir($dir);
}
