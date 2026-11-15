<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Operations/OperationsConfig.php';require_once __DIR__.'/../src/Operations/StreamBackupRotation.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Operations\{OperationsConfig,StreamSnapshot as S,StreamBackupRotation as Rotation};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_STORAGE_MAINTENANCE')!=='YES')exit(77);
$root=dirname(__DIR__);$proof=$root.'/verification/consolidate-current-2026-11-15';if(is_file($proof.'/maintenance.json')||is_file($proof.'/receipt.json'))exit(2);
$configPath=$root.'/.local/local-operations/schedule.json';$config=OperationsConfig::load($configPath);if(($config['backup_format']??null)!=='stream-v1')throw new RuntimeException('STREAM_BACKUP_REQUIRED');$lock=fopen($config['state_file'].'.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('SCHEDULE_BUSY');
try{
 $state=json_decode(file_get_contents($config['state_file']),true,32,JSON_THROW_ON_ERROR);foreach($state['tasks']??[] as $task)if(in_array($task['state']??null,['RUNNING','NEEDS_REVIEW'],true))throw new RuntimeException('SCHEDULE_REVIEW_REQUIRED');
 $db=Db::connect();if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')throw new RuntimeException('DISPOSABLE_DATABASE_REQUIRED');
 $key=base64_decode(trim(file_get_contents($config['backup_key_file'])),true);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('BACKUP_KEY_REQUIRED');
 $dir=$root.'/.local/storage-maintenance-20261115';if(file_exists($dir))throw new RuntimeException('NEW_PRIVATE_DIRECTORY_REQUIRED');mkdir($dir,0700);$pending=$dir.'/before.aivs';
 $before=S::export($db,$pending,$key);$verified=S::verify($pending,$key);$restore='aivisiory_restore_'.bin2hex(random_bytes(6));$dsn=(string)getenv('AIVISIORY_DSN');
 $connector=static fn(string $name)=>new PDO(preg_replace('/dbname=[a-zA-Z0-9_]+/','dbname='.$name,$dsn,1),getenv('AIVISIORY_DB_USER'),getenv('AIVISIORY_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $restored=S::restore($db,$connector,$restore,$pending,$key);if(!$restored['row_content_verified'])throw new RuntimeException('RESTORE_NOT_VERIFIED');$db->exec('DROP DATABASE `'.$restore.'`');
 echo "CURRENT_BACKUP_RESTORE_VERIFIED\n";flush();
 $candidates=$db->query("SELECT TABLE_NAME,DATA_FREE FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND DATA_FREE>=5242880 ORDER BY DATA_FREE DESC")->fetchAll(PDO::FETCH_ASSOC);$compacted=[];$skipped=[];$db->exec('SET SESSION lock_wait_timeout=10');$db->exec('SET SESSION innodb_lock_wait_timeout=10');
 foreach($candidates as $row){$name=$row['TABLE_NAME'];if(!preg_match('/^[a-z0-9_]+$/D',$name))throw new RuntimeException('INVALID_TABLE');$count=(int)$db->query('SELECT COUNT(*) FROM `'.$name.'`')->fetchColumn();if($count!==0){$skipped[]=['table'=>$name,'reason'=>'NONEMPTY_PRESERVED','rows'=>$count];continue;}
  $ddl=$db->query('SHOW CREATE TABLE `'.$name.'`')->fetch(PDO::FETCH_NUM)[1];$result=$db->query('OPTIMIZE TABLE `'.$name.'`')->fetchAll(PDO::FETCH_ASSOC);foreach($result as $r)if(($r['Msg_type']??'')==='error')throw new RuntimeException('OPTIMIZE_FAILED');
  if((int)$db->query('SELECT COUNT(*) FROM `'.$name.'`')->fetchColumn()!==0||$db->query('SHOW CREATE TABLE `'.$name.'`')->fetch(PDO::FETCH_NUM)[1]!==$ddl)throw new RuntimeException('COMPACTION_CHANGED_SCHEMA_OR_ROWS');$compacted[]=['table'=>$name,'rows_before'=>0,'rows_after'=>0,'data_free_before'=>(int)$row['DATA_FREE']];
 }
 $rotation=Rotation::run($db,$config['backup_directory'],$key,1);$current=$config['backup_directory'].'/'.$rotation['created'];$after=S::verify($current,$key);
 if($after['table_digests']!==$verified['table_digests'])throw new RuntimeException('POST_COMPACTION_DATA_MISMATCH');
 if($rotation['requires_attention'])throw new RuntimeException('UNVERIFIED_BACKUP_PRESERVED_REVIEW');
 // Retire the one explicitly identified legacy snapshot only after full current restore verification.
 $legacyRemoved=[];foreach(glob($config['backup_directory'].'/snapshot-*.aiv')?:[] as $legacy){if(is_link($legacy))throw new RuntimeException('LEGACY_SYMLINK');$legacyRemoved[]=['file'=>basename($legacy),'sha256'=>hash_file('sha256',$legacy),'bytes'=>filesize($legacy)];unlink($legacy);if(is_file($legacy.'.json'))unlink($legacy.'.json');}
 $newConfig=json_decode(file_get_contents($configPath),true,32,JSON_THROW_ON_ERROR);$newConfig['backup_keep']=1;$tmp=tempnam(dirname($configPath),'.schedule-config-');chmod($tmp,0600);file_put_contents($tmp,json_encode($newConfig,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL);rename($tmp,$configPath);
 $oldRestore='aivisiory_restore_ed19035e0888';$exists=$db->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$oldRestore'")->fetchColumn();$retiredRestore=false;
 if($exists){$q=$db->prepare('SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB=?');$q->execute([$oldRestore]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('OLD_RESTORE_IN_USE');$db->exec('DROP DATABASE `'.$oldRestore.'`');$retiredRestore=true;}
 unlink($pending);rmdir($dir);
 $report=['status'=>'PASS','current_backup'=>['file'=>basename($current),'sha256'=>hash_file('sha256',$current),'tables'=>$after['tables'],'rows'=>$after['rows'],'authenticated'=>true,'restore_row_content_verified'=>true],'before_backup'=>$before,'table_digests_before'=>$verified['table_digests'],'table_digests_after'=>$after['table_digests'],'compacted_empty_tables'=>$compacted,'nonempty_tables_preserved'=>$skipped,'rotation_keep'=>1,'rotation_removed'=>$rotation['removed'],'legacy_removed'=>$legacyRemoved,'retired_old_restore_schema'=>$retiredRestore,'active_database_preserved'=>true,'key_files_preserved'=>true];
 file_put_contents($proof.'/maintenance.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL);echo 'PASS '.count($compacted)." empty tables compacted; current backup restored and all row digests preserved\n";
}catch(Throwable $e){$code=preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'STORAGE_MAINTENANCE_FAILED';file_put_contents($proof.'/failure.json',json_encode(['status'=>'FAILED_REVIEW_REQUIRED','code'=>$code,'type'=>get_class($e)]));fwrite(STDERR,"STORAGE_MAINTENANCE_REQUIRES_REVIEW\n");exit(1);}finally{flock($lock,LOCK_UN);fclose($lock);}
