<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/LocalSchedule.php';use AIVisiory\Operations\LocalSchedule as S;
$dir=sys_get_temp_dir().'/aiv-schedule-'.bin2hex(random_bytes(5));mkdir($dir,0700);$file=$dir.'/state.json';$calls=0;$tasks=[['id'=>'health','interval_seconds'=>60,'enabled'=>true]];$n=0;
function lsOk(bool $v,string $s):void{global $n;if(!$v)throw new RuntimeException($s);$n++;}
try{
 $run=function()use(&$calls){$calls++;return ['ok'=>true];};lsOk(S::tick($file,$tasks,$run,100)['state']==='OK'&&$calls===1,'first due');S::tick($file,$tasks,$run,159);lsOk($calls===1,'not due');S::tick($file,$tasks,$run,160);lsOk($calls===2,'scheduled repeat');
 $lock=fopen($file.'.lock','c');flock($lock,LOCK_EX);lsOk(S::tick($file,$tasks,$run,300)['state']==='BUSY'&&$calls===2,'one worker lock');flock($lock,LOCK_UN);fclose($lock);
 $attention=S::tick($file,$tasks,fn()=>['requires_attention'=>true],230);lsOk($attention['state']==='ATTENTION','health attention propagated');
 $r=S::tick($file,$tasks,fn()=>throw new RuntimeException('secret password=not-for-log'),300);$state=json_decode(file_get_contents($file),true);lsOk($r['state']==='ATTENTION'&&$state['tasks']['health']['error']==='TASK_FAILED','failure redacted');lsOk(!str_contains(file_get_contents($file),'password'),'no sensitive error text');
 file_put_contents($file,json_encode(['version'=>1,'tasks'=>['health'=>['state'=>'RUNNING']]]));$r=S::tick($file,$tasks,$run,1000);lsOk($r['state']==='ATTENTION'&&$calls===2,'crashed work not replayed');S::tick($file,$tasks,$run,1100);lsOk($calls===2,'needs review persists');lsOk((fileperms($file)&0777)===0600,'private state');
 try{S::tick($file,[['id'=>'shell','interval_seconds'=>60,'enabled'=>true]],$run,1);throw new LogicException('arbitrary task accepted');}catch(InvalidArgumentException $e){lsOk(true,'fixed task allowlist');}
 echo "PASS $n local schedule assertions\n";
}finally{foreach(glob($dir.'/*')?:[] as $p)unlink($p);rmdir($dir);}
