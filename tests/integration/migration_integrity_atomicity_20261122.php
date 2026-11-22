<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/MigrationIntegrity.php';
use AIVisiory\Infrastructure\{Db,MigrationIntegrity as Integrity};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=Db::connect();$dir=sys_get_temp_dir().'/migration-atomicity-'.bin2hex(random_bytes(8));mkdir($dir,0700);$temporary=[];$n=0;
function mai(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
function deniedMigration(callable $action,string $code):void{try{$action();throw new LogicException('EXPECTED_MIGRATION_DENIAL');}catch(RuntimeException $e){mai($e->getMessage()===$code,'exact denial '.$code);}}
try{
 // Both persistent metadata tables must already exist; never create/alter them here.
 $baseline=[];foreach(['schema_migrations','schema_migration_integrity'] as $table){$q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('PERSISTENT_METADATA_REQUIRED');$baseline[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY filename')->fetchAll(PDO::FETCH_ASSOC);}
 $db->exec('CREATE TEMPORARY TABLE schema_migrations(filename VARCHAR(190) PRIMARY KEY) ENGINE=InnoDB');$temporary[]='schema_migrations';
 $db->exec("CREATE TEMPORARY TABLE schema_migration_integrity(filename VARCHAR(190) PRIMARY KEY,sha256 CHAR(64) NOT NULL,origin VARCHAR(32) NOT NULL,CHECK(filename<>'002_beta.sql')) ENGINE=InnoDB");$temporary[]='schema_migration_integrity';
 $a=$dir.'/001_alpha.sql';$b=$dir.'/002_beta.sql';file_put_contents($a,'SELECT 1;');file_put_contents($b,'SELECT 2;');$files=[$a,$b];
 $db->exec("INSERT INTO schema_migrations VALUES('001_alpha.sql'),('002_beta.sql')");
 $state=Integrity::inspect($db,$files);mai($state['initialized']&&$state['missing']===['001_alpha.sql','002_beta.sql']&&$state['changed']===[],'missing hashes discovered');
 deniedMigration(fn()=>Integrity::recordMissing($db,$files,['001_alpha.sql'],false),'MIGRATION_INTEGRITY_BASELINE_REQUIRED');mai((int)$db->query('SELECT COUNT(*) FROM schema_migration_integrity')->fetchColumn()===0,'baseline denial writes nothing');
 try{Integrity::recordMissing($db,$files,[],true);throw new LogicException('SQL_FAILURE_NOT_INJECTED');}catch(PDOException $e){mai((int)($e->errorInfo[1]??0)===3819,'second insert fails CHECK after first insert');}
 mai(!$db->inTransaction()&&(int)$db->query('SELECT COUNT(*) FROM schema_migration_integrity')->fetchColumn()===0,'whole hash batch rolled back');
 $db->exec('DROP TEMPORARY TABLE schema_migration_integrity');array_pop($temporary);
 $db->exec('CREATE TEMPORARY TABLE schema_migration_integrity(filename VARCHAR(190) PRIMARY KEY,sha256 CHAR(64) NOT NULL,origin VARCHAR(32) NOT NULL) ENGINE=InnoDB');$temporary[]='schema_migration_integrity';
 $state=Integrity::recordMissing($db,$files,['001_alpha.sql'],true);mai($state['missing']===[]&&$state['changed']===[],'explicit baseline commits exact hashes');
 $rows=$db->query('SELECT filename,sha256,origin FROM schema_migration_integrity ORDER BY filename')->fetchAll(PDO::FETCH_ASSOC);mai($rows===[['filename'=>'001_alpha.sql','sha256'=>hash_file('sha256',$a),'origin'=>'APPLIED_WITH_HASH'],['filename'=>'002_beta.sql','sha256'=>hash_file('sha256',$b),'origin'=>'LEGACY_BASELINE']],'origins and hashes correct');
 Integrity::recordMissing($db,$files,[],false);mai($db->query('SELECT filename,sha256,origin FROM schema_migration_integrity ORDER BY filename')->fetchAll(PDO::FETCH_ASSOC)===$rows,'replay has no duplicate or rewrite');
 file_put_contents($b,'SELECT 22;');$changed=Integrity::inspect($db,$files);mai($changed['changed']===['002_beta.sql'],'source drift detected');deniedMigration(fn()=>Integrity::recordMissing($db,$files,[],true),'MIGRATION_CONTENT_MISMATCH');mai($db->query('SELECT filename,sha256,origin FROM schema_migration_integrity ORDER BY filename')->fetchAll(PDO::FETCH_ASSOC)===$rows,'drift cannot overwrite recorded hash');file_put_contents($b,'SELECT 2;');
 $db->exec("INSERT INTO schema_migration_integrity VALUES('orphan.sql',REPEAT('a',64),'LEGACY_BASELINE')");$orphan=Integrity::inspect($db,$files);mai($orphan['unknown']===['orphan.sql'],'orphan integrity row detected');deniedMigration(fn()=>Integrity::assertUnchanged($orphan),'MIGRATION_CONTENT_MISMATCH');$db->exec("DELETE FROM schema_migration_integrity WHERE filename='orphan.sql'");
 $db->beginTransaction();Integrity::recordMissing($db,$files,[],false);mai($db->inTransaction(),'caller transaction remains owned by caller');$db->rollBack();
 foreach(array_reverse($temporary) as $table)$db->exec('DROP TEMPORARY TABLE '.$table);$temporary=[];
 foreach($baseline as $table=>$rows)mai($db->query('SELECT * FROM '.$table.' ORDER BY filename')->fetchAll(PDO::FETCH_ASSOC)===$rows,'persistent '.$table.' unchanged');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual MySQL session-local temporary metadata tables,SQL failure batch rollback,hash/origin/replay/drift/orphan guards;persistent migration history unchanged;not migration DDL/restore/concurrency acceptance']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();foreach(array_reverse($temporary) as $table)$db->exec('DROP TEMPORARY TABLE IF EXISTS '.$table);foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);
}
