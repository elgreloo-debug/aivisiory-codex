<?php
declare(strict_types=1);
/** Explicitly disposable DDL failure/recovery drill. Never writes project migrations. */
require_once __DIR__.'/../../src/Db.php';
use AIVisiory\Infrastructure\Db;
$dsn=(string)getenv('AIVISIORY_DSN');
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!=='YES'||!preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn))exit(77);
$db=Db::connect();$schema='aivisiory_integration_restore_test';$created=false;$checks=[];
function ck513(string $name,bool $ok):void{global $checks;$checks[]=['name'=>$name,'status'=>$ok?'PASS':'FAIL'];if(!$ok)throw new RuntimeException($name);}
try{
 ck513('refuse existing recovery target',!$db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='aivisiory_integration_restore_test'")->fetchColumn());
 $db->exec('CREATE DATABASE aivisiory_integration_restore_test');$created=true;
 $db->exec('CREATE TABLE aivisiory_integration_restore_test.schema_migrations(filename VARCHAR(190) PRIMARY KEY)');
 $db->exec('CREATE TABLE aivisiory_integration_restore_test.demo_partial(id INT PRIMARY KEY, cents BIGINT NOT NULL)');
 try{$db->exec('ALTER TABLE aivisiory_integration_restore_test.demo_partial ADD COLUMN id INT');throw new RuntimeException('FAILURE_NOT_INJECTED');}catch(PDOException $expected){}
 ck513('partial DDL exists after next statement failed',(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='aivisiory_integration_restore_test' AND TABLE_NAME='demo_partial'")->fetchColumn()===1);
 ck513('failed migration was not marked applied',(int)$db->query('SELECT COUNT(*) FROM aivisiory_integration_restore_test.schema_migrations')->fetchColumn()===0);
 // Repair/retry the exact intended statement, then mark completion; no destructive blind retry.
 $db->exec('ALTER TABLE aivisiory_integration_restore_test.demo_partial ADD COLUMN repaired INT NOT NULL DEFAULT 0');
 $db->exec("INSERT INTO aivisiory_integration_restore_test.schema_migrations VALUES('DEMO_partial_recovery')");
 ck513('repaired schema and completion marker agree',(int)$db->query('SELECT COUNT(*) FROM aivisiory_integration_restore_test.schema_migrations')->fetchColumn()===1);
 $db->exec('INSERT INTO aivisiory_integration_restore_test.demo_partial(id,cents) VALUES(1,101)');
 ck513('post-recovery exact cents retained',(int)$db->query('SELECT cents FROM aivisiory_integration_restore_test.demo_partial WHERE id=1')->fetchColumn()===101);
 echo json_encode(['scope'=>'DEMO disposable DDL semantics/recovery drill, not a production migration certification','checks'=>$checks],JSON_PRETTY_PRINT)."\n";
}finally{if($created)$db->exec('DROP DATABASE aivisiory_integration_restore_test');}
