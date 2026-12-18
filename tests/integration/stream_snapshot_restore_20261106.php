<?php
declare(strict_types=1);
require_once __DIR__."/../../src/DataLifecycle/ReviewPolicy.php";
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Operations/StreamSnapshot.php';
use AIVisiory\Operations\StreamSnapshot as S;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_STREAM_RESTORE_DRILL')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(5));$table='stream_probe_'.$tag;$huge='aa_stream_limit_'.$tag;$name='aivisiory_restore_'.bin2hex(random_bytes(6));$badName='aivisiory_restore_'.bin2hex(random_bytes(6));$dir=sys_get_temp_dir().'/stream-drill-'.$tag;mkdir($dir,0700);$key=random_bytes(32);$n=0;$target=null;$ownsRestore=false;$mode=$db->query('SELECT @@session.sql_mode')->fetchColumn();$start=hrtime(true);
function sd(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException($label);}
$connector=static function(string $schema):PDO{$dsn=preg_replace('/dbname=[a-zA-Z0-9_]+/','dbname='.$schema,(string)getenv('AIVISIORY_DSN'),1);return new PDO($dsn,getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);};
try{
 $db->exec('CREATE TABLE `'.$table.'` (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,base_value INT NOT NULL,payload VARBINARY(80) NOT NULL,optional_value VARBINARY(8) NULL,doubled BIGINT GENERATED ALWAYS AS (base_value*2) STORED,stamp TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)) ENGINE=InnoDB');
 if(!in_array('NO_AUTO_VALUE_ON_ZERO',explode(',',$mode),true))$db->prepare('SET SESSION sql_mode=?')->execute([$mode.',NO_AUTO_VALUE_ON_ZERO']);
 $payload=substr(str_repeat("\0\xff\x80aiv-test-",8),0,80);$payload=str_pad($payload,80,"\0");$q=$db->prepare('INSERT INTO `'.$table.'`(id,base_value,payload,optional_value) VALUES'.implode(',',array_fill(0,500,'(?,?,?,?)')));$db->beginTransaction();
 for($base=0;$base<1000000;$base+=500){$params=[];for($i=$base;$i<$base+500;$i++)array_push($params,$i,$i,$payload,$i%2?"\0\xffvalue":null);$q->execute($params);}$db->commit();sd((int)$db->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()===1000000,'million source rows');
 $archive=$dir.'/snapshot.aivs';$buffered=$db->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);$zone=$db->query('SELECT @@session.time_zone')->fetchColumn();$metadata=S::export($db,$archive,$key);sd($metadata['bytes']>67108864&&$metadata['verified']===true,'archive beyond64MiB authenticated');sd(($db->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY)===$buffered)&&$db->query('SELECT @@session.time_zone')->fetchColumn()===$zone&&!$db->inTransaction(),'source session settings restored');sd((fileperms($archive)&0077)===0,'private encrypted file');
 try{S::restore($db,$connector,$badName,$archive,random_bytes(32));throw new LogicException('wrong key restored');}catch(DomainException $e){sd($e->getMessage()==='BACKUP_AUTHENTICATION_FAILED','wrong key before DDL');}
 $q=$db->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$badName]);sd((int)$q->fetchColumn()===0,'no schema created for unauthenticated backup');
 $restored=S::restore($db,$connector,$name,$archive,$key);$ownsRestore=true;$target=$connector($name);sd($restored['row_content_verified']&&$restored['rows']===$metadata['rows'],'all restored table contents verified');
 $r=$target->query('SELECT COUNT(*) AS n,SUM(id) AS ids,SUM(doubled) AS generated_sum,SUM(optional_value IS NULL) AS nulls FROM `'.$table.'`')->fetch(PDO::FETCH_ASSOC);sd((int)$r['n']===1000000&&$r['ids']==='499999500000'&&$r['generated_sum']==='999999000000'&&(int)$r['nulls']===500000,'independent counts,generated values,nulls');
 $r=$target->query('SELECT id,payload,optional_value FROM `'.$table.'` WHERE id=0')->fetch(PDO::FETCH_ASSOC);sd((int)$r['id']===0&&$r['payload']===$payload&&$r['optional_value']===null,'auto-increment zero,binary NUL and nonUTF8 preserved');
 // Verify failure before row allocation and cleanup without rescanning the large probe.
 $db->exec('CREATE TABLE `'.$huge.'` (id INT PRIMARY KEY,payload LONGBLOB NOT NULL) ENGINE=InnoDB');$db->prepare('INSERT INTO `'.$huge.'` VALUES(1,?)')->execute([str_repeat('x',7340032)]);
 try{S::export($db,$dir.'/oversized.aivs',$key);throw new LogicException('oversized row exported');}catch(LengthException $e){sd($e->getMessage()==='BACKUP_RECORD_LIMIT','oversized row rejected server-side');}sd(!file_exists($dir.'/oversized.aivs')&&!$db->inTransaction(),'failed export leaves no partial file/transaction');$db->exec('DROP TABLE `'.$huge.'`');
 // A small, independently framed valid archive exercises the existing-schema guard.
 [$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);$tiny="AIVSS1\0".$header;$records=[['kind'=>'manifest','format'=>'aivisiory-stream-v1','created_at'=>'2026-11-06T00:00:00Z','tables'=>['probe'=>['ddl'=>'CREATE TABLE `probe` (`id` int) ENGINE=InnoDB','columns'=>['id'],'generated'=>[]]]],['kind'=>'table_end','table'=>'probe','rows'=>0,'digest'=>str_repeat('0',64)],['kind'=>'end','tables'=>1,'rows'=>0]];
 foreach($records as $i=>$r){$c=sodium_crypto_secretstream_xchacha20poly1305_push($state,json_encode($r),"AIVSS1\0",$i===2?SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL:0);$tiny.=pack('N',strlen($c)).$c;}file_put_contents($dir.'/tiny.aivs',$tiny);
 try{S::restore($db,$connector,$name,$dir.'/tiny.aivs',$key);throw new LogicException('existing schema overwritten');}catch(DomainException $e){sd($e->getMessage()==='REFUSE_EXISTING_RESTORE_SCHEMA','existing schema protected');}
 sd((int)$target->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()===1000000,'existing restored rows preserved');
 $report=['status'=>'PASS','assertions'=>$n,'fixture_rows'=>1000000,'archive_bytes'=>$metadata['bytes'],'tables'=>$metadata['tables'],'total_restored_rows'=>$restored['rows'],'duration_seconds'=>round((hrtime(true)-$start)/1e9,3),'peak_php_bytes'=>memory_get_peak_usage(true),'scope'=>'Actual full-schema local export/isolated restore beyond64MiB, one-million binary/generated/timestamp rows, wrong-key and oversized-row guards. No offsite/PITR/failover certification.'];
 $report["local_drill"]=\AIVisiory\DataLifecycle\ReviewPolicy::recovery(null,$report["duration_seconds"]);
 if (!$report["local_drill"]["within_rto"]) throw new RuntimeException("RTO_EXCEEDED");
 $out=getenv('AIVISIORY_STREAM_OUT');if($out){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file($out.'/receipt.json')||is_file($out.'/restore-drill.json'))throw new RuntimeException('INVALID_OUTPUT');file_put_contents($out.'/restore-drill.json',json_encode($report,JSON_PRETTY_PRINT)."\n");}echo json_encode($report)."\n";
}finally{
 if($db->inTransaction())$db->rollBack();$target=null;if($ownsRestore)$db->exec('DROP DATABASE `'.$name.'`');$db->exec('DROP TABLE IF EXISTS `'.$huge.'`');$db->exec('DROP TABLE IF EXISTS `'.$table.'`');$db->prepare('SET SESSION sql_mode=?')->execute([$mode]);foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);
}
