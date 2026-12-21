<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/RawSourceImport.php';
use AIVisiory\ServiceWorkbench\RawSourceImport as R;
if(!str_contains(sys_get_temp_dir(),'/aivisiory-staging-test-'))throw new RuntimeException('ISOLATED_TEMP_REQUIRED');
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$dir=sys_get_temp_dir().'/aivisiory-source-imports';mkdir($dir,0700);$target=sys_get_temp_dir().'/sentinel';file_put_contents($target,'PRESERVE');chmod($target,0644);putenv('AIVISIORY_PILOT_LIMITS=YES');
function rs(bool $b,string $why):void{global $n;if(!$b)throw new RuntimeException($why);$n++;}
function sourceAttempt():void{global $f,$db;$stream=fopen('php://temp','w+b');fwrite($stream,'[]');rewind($stream);try{R::run($db,$f->tenant,$f->user,'large',['project_id'=>$f->projects[0],'service'=>'gsc','metadata'=>['start'=>'2026-10-01','end'=>'2026-10-31'],'format'=>'json','request_key'=>bin2hex(random_bytes(16)),'lang'=>'en','sha256'=>str_repeat('0',64)],$stream);}finally{fclose($stream);}}
function storageReject():void{try{sourceAttempt();throw new LogicException('unsafe storage accepted');}catch(RuntimeException $e){rs($e->getMessage()==='SOURCE_STORAGE_UNAVAILABLE','storage fail closed');}}
try{
 symlink($target,$dir.'/allocation.lock');storageReject();rs(file_get_contents($target)==='PRESERVE'&&(fileperms($target)&0777)===0644,'symlink target unchanged');unlink($dir.'/allocation.lock');
 file_put_contents($dir.'/allocation.lock','');chmod($dir.'/allocation.lock',0644);storageReject();rs((fileperms($dir.'/allocation.lock')&0777)===0644,'unsafe existing permissions not silently repaired');chmod($dir.'/allocation.lock',0600);
 $lock='raw-source:'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,12).':'.$f->projects[0];$attempt=$dir.'/attempt-'.hash('sha256',$lock.':'.$f->tenant.':'.$f->user);
 symlink($target,$attempt);storageReject();rs(file_get_contents($target)==='PRESERVE','attempt link unchanged');unlink($attempt);
 mkdir($attempt,0700);storageReject();rmdir($attempt);
 file_put_contents($attempt,str_repeat('x',4097));chmod($attempt,0600);storageReject();rs(filesize($attempt)===4097,'oversized quota cache preserved,not reset');unlink($attempt);
 foreach(['attempt-notes','source-notes.json','source-'.str_repeat('a',32).'.bak'] as $name) {
  $probe=$dir.'/'.$name;
  file_put_contents($probe,'PRESERVE');
  chmod($probe,0600);
  touch($probe,time()-4000);
  storageReject();
  rs(is_file($probe)&&file_get_contents($probe)==='PRESERVE','unrecognized file removed: '.$name);
  unlink($probe);
 }
 $old=$dir.'/source-'.str_repeat('d',32).'.csv';
 file_put_contents($old,'staged');chmod($old,0600);touch($old,time()-4000);
 $other=$dir.'/source-'.str_repeat('e',32).'.json';
 link($old,$other);storageReject();rs(is_file($old)&&is_file($other),'linked sources preserved');unlink($other);
 file_put_contents($attempt,'[]');chmod($attempt,0600);touch($attempt,time()-4000);
 $writer=fopen($old,'rb');$quota=fopen($attempt,'rb');
 rs(flock($writer,LOCK_EX)&&flock($quota,LOCK_EX),'writer locks');
 storageReject();
 rs(file_get_contents($old)==='staged'&&file_get_contents($attempt)==='[]','active files preserved');
 fclose($quota);
 try{sourceAttempt();throw new LogicException('hash accepted');}catch(DomainException $e){rs($e->getMessage()==='LARGE_SOURCE_CHANGED','locked source not reclaimed');}
 rs(is_file($old)&&count(json_decode(file_get_contents($attempt),true))===1,'only expired quota reclaimed');
 rename($old,$other);file_put_contents($old,'replacement');chmod($old,0600);
 rs(!\AIVisiory\ServiceWorkbench\StagingFiles::sameFile($old,$writer),'replacement mismatch');
 fclose($writer);unlink($old);
 file_put_contents($attempt,json_encode(array_fill(0,20,time())));chmod($attempt,0600);
 try{sourceAttempt();throw new LogicException('rate limit ignored');}catch(RuntimeException $e){rs($e->getMessage()==='IMPORT_RATE_LIMIT','quota checked');}
 unlink($attempt);
 try{sourceAttempt();throw new LogicException('hash accepted');}catch(DomainException $e){rs($e->getMessage()==='LARGE_SOURCE_CHANGED','safe storage reaches source hash validation');}
 rs(glob($dir.'/source-*')===[],'no orphan source');$q=$db->prepare('SELECT IS_USED_LOCK(?)');$q->execute([$lock]);rs($q->fetchColumn()===null,'project lock released');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Isolated staging symlink,permissions,non-file rate cache,hash cleanup,lock release;no data modified']).PHP_EOL;
}finally{foreach(glob($dir.'/*') as $p){if(is_dir($p)&&!is_link($p))rmdir($p);else unlink($p);}rmdir($dir);unlink($target);$f->cleanup();}
