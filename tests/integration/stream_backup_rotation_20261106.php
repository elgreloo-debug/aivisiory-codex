<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Operations/StreamBackupRotation.php';
use AIVisiory\Operations\StreamBackupRotation as R;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=AIVisiory\Infrastructure\Db::connect();$dir=sys_get_temp_dir().'/stream-rotation-'.bin2hex(random_bytes(8));mkdir($dir,0700);$key=random_bytes(32);$n=0;
function sr(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException($label);}
try{
 file_put_contents($dir.'/snapshot-legacy.aiv','legacy-sentinel');file_put_contents($dir.'/unowned.aivs','unknown-sentinel');
 $a=R::run($db,$dir,$key,2);$b=R::run($db,$dir,$key,2);$c=R::run($db,$dir,$key,2);sr($c['verified']&&$c['retained']===2&&count($c['removed'])===1,'bounded authenticated rotation');sr(!file_exists($dir.'/'.$a['created'])&&is_file($dir.'/'.$b['created'])&&is_file($dir.'/'.$c['created']),'oldest owned archive removed');sr(R::verifyDirectory($dir,$key)['ok'],'directory auth check');
 $path=$dir.'/'.$b['created'];file_put_contents($path,'x',FILE_APPEND);$m=json_decode(file_get_contents($path.'.json'),true);$m['sha256']=hash_file('sha256',$path);$m['bytes']=filesize($path);file_put_contents($path.'.json',json_encode($m));
 $d=R::run($db,$dir,$key,1);sr(is_file($path)&&in_array(basename($path),$d['unverified_preserved'],true)&&$d['requires_attention'],'matching checksum does not replace final authentication');sr(!R::verifyDirectory($dir,$key)['ok'],'damaged archive reported');
 sr(file_get_contents($dir.'/snapshot-legacy.aiv')==='legacy-sentinel'&&file_get_contents($dir.'/unowned.aivs')==='unknown-sentinel','legacy and unowned preserved');
 $e=R::run($db,$dir,random_bytes(32),1);sr(is_file($dir.'/'.$d['created'])&&$e['requires_attention'],'old-key archives preserved during key change');
 $lock=fopen($dir.'/stream-rotation.lock','c');flock($lock,LOCK_EX);try{R::run($db,$dir,$key,1);throw new LogicException('parallel rotation allowed');}catch(DomainException $e){sr($e->getMessage()==='BACKUP_ROTATION_BUSY','single nonblocking rotation lock');}finally{flock($lock,LOCK_UN);fclose($lock);}
 $report=['status'=>'PASS','assertions'=>$n,'scope'=>'Own temporary archives: authenticated retention, corruption/foreign-key preservation, unknown/legacy preservation and lock. No offsite or provider.'];$out=getenv('AIVISIORY_STREAM_OUT');if($out){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file($out.'/receipt.json')||is_file($out.'/rotation.json'))throw new RuntimeException('INVALID_OUTPUT');file_put_contents($out.'/rotation.json',json_encode($report,JSON_PRETTY_PRINT)."\n");}echo json_encode($report)."\n";
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
