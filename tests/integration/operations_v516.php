<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Operations/EncryptedSnapshot.php';require_once __DIR__.'/../../src/Operations/AlertSpool.php';
use AIVisiory\Operations\{EncryptedSnapshot as B,AlertSpool as A};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=\AIVisiory\Infrastructure\Db::connect();$name='aivisiory_restore_'.bin2hex(random_bytes(6));$dir=sys_get_temp_dir().'/aiv-ops-'.bin2hex(random_bytes(8));mkdir($dir,0700);$file=$dir.'/snapshot.aiv';$key=random_bytes(32);$created=false;$checks=[];
try{
 $base=['requires_attention'=>false,'stale_running'=>0,'terminal_unreconciled'=>0,'oldest_pending_seconds'=>0];
 $a=A::record($dir.'/alerts',$base);$b=A::record($dir.'/alerts',$base);if(!$a['emitted']||$b['emitted'])throw new RuntimeException('alert dedupe');$checks[]='alert dedupe';
 $base['stale_running']=1;$base['requires_attention']=true;if(!A::record($dir.'/alerts',$base)['requires_attention'])throw new RuntimeException('alert absent');$base['stale_running']=0;$base['requires_attention']=false;A::record($dir.'/alerts',$base);$checks[]='attention and recovery transitions';
 $meta=B::export($db,$file,$key);$snapshot=B::read($file,$key);if(!$meta['encrypted']||fileperms($file)%512!==0600)throw new RuntimeException('private encrypted backup');$checks[]='AES-GCM encrypted private snapshot';
 try{B::read($file,random_bytes(32));throw new LogicException('wrong key accepted');}catch(DomainException $e){}$checks[]='wrong key rejected';
 $blob=file_get_contents($file);$blob[strlen($blob)-1]=chr(ord($blob[strlen($blob)-1])^1);file_put_contents($dir.'/corrupt.aiv',$blob);try{B::read($dir.'/corrupt.aiv',$key);throw new LogicException('tamper accepted');}catch(DomainException $e){}$checks[]='tamper rejected';
 $connector=fn($n)=>new PDO(str_replace('dbname=aivisiory_integration_test;','dbname='.$n.';',(string)getenv('AIVISIORY_DSN')),getenv('AIVISIORY_DB_USER'),getenv('AIVISIORY_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $result=B::restore($db,$connector,$name,$file,$key);$created=true;$restored=$connector($name);
 foreach($snapshot['tables'] as $table=>$data){$old=array_map(fn($r)=>json_encode($r),$data['rows']);$new=[];foreach($restored->query('SELECT * FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $row){foreach($row as &$v)$v=$v===null?null:base64_encode((string)$v);unset($v);$new[]=json_encode($row);}sort($old);sort($new);if($old!==$new)throw new RuntimeException('restore mismatch '.$table);}$checks[]='all tables and binary-safe row contents restored';
 try{B::restore($db,$connector,$name,$file,$key);throw new LogicException('existing schema overwritten');}catch(DomainException $e){}$checks[]='existing restore schema preserved';
 file_put_contents(__DIR__.'/../../verification/v516/operations.json',json_encode(['scope'=>'Local encrypted logical backup/isolated restore and alert spool; no offsite/email delivery','checks'=>$checks,'backup'=>$meta,'restore'=>$result],JSON_PRETTY_PRINT));echo 'PASS '.count($checks)." operational checks\n";
}finally{if($created)$db->exec('DROP DATABASE `'.$name.'`');foreach(glob($dir.'/alerts/*')?:[] as $p)unlink($p);if(is_dir($dir.'/alerts'))rmdir($dir.'/alerts');foreach(glob($dir.'/*')?:[] as $p)if(is_file($p))unlink($p);rmdir($dir);}
