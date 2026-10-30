<?php
declare(strict_types=1);
/** Disposable-only recovery drill. Not a production backup utility. No external binaries needed. */
require_once __DIR__.'/../../src/Db.php';
$dsn=(string)getenv('AIVISIORY_DSN');
$localDsn=preg_match('/^mysql:host=127\.0\.0\.1;port=[0-9]+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn)===1;
$composeDsn=getenv('AIVISIORY_DOCKER_TEST_RUNNER')==='YES'&&preg_match('/^mysql:host=mysql;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn)===1;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!=='YES'||!($localDsn||$composeDsn))exit(77);
$source=\AIVisiory\Infrastructure\Db::connect();$targetName='aivisiory_integration_restore_test';$created=false;$probe=false;$checks=[];
function ident453(string $s):string{return '`'.str_replace('`','``',$s).'`';}
function snapshot453(PDO $db):array{
 $out=[];foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){
  $rows=[];foreach($db->query('SELECT * FROM '.ident453($table))->fetchAll(PDO::FETCH_ASSOC) as $row){foreach($row as &$v)$v=$v===null?null:base64_encode((string)$v);unset($v);$rows[]=json_encode($row,JSON_THROW_ON_ERROR);}sort($rows,SORT_STRING);
  $out[$table]=['count'=>count($rows),'sha256'=>hash('sha256',implode("\n",$rows))];
 }ksort($out);return $out;
}
function checkRestore453(string $name,bool $ok):void{global $checks;$checks[]=['test'=>$name,'status'=>$ok?'PASS':'FAIL'];if(!$ok)throw new RuntimeException($name);}
try{
 checkRestore453('target must not pre-exist',!$source->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='aivisiory_integration_restore_test'")->fetchColumn());
 checkRestore453('canary must not pre-exist',!$source->query("SHOW TABLES LIKE '_aiv_restore_probe'")->fetchColumn());
 $source->exec('CREATE TABLE _aiv_restore_probe(id INT PRIMARY KEY,cents BIGINT NOT NULL,label VARCHAR(80) CHARACTER SET utf8mb4,raw_bytes VARBINARY(16))');$probe=true;
 $source->prepare('INSERT INTO _aiv_restore_probe VALUES(?,?,?,?)')->execute([1,101,'Перевірка восстановления',"\0\xff\n"]);
 $source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$source->beginTransaction();
 $before=snapshot453($source);$backup=[];
 foreach(array_keys($before) as $table){$ddl=$source->query('SHOW CREATE TABLE '.ident453($table))->fetch(PDO::FETCH_NUM);$rows=$source->query('SELECT * FROM '.ident453($table))->fetchAll(PDO::FETCH_ASSOC);$backup[$table]=['ddl'=>$ddl[1],'rows'=>$rows];}
 $source->commit();
 // Serialize binary-safe backup bytes and read those bytes back, rather than copying live rows.
 $blob=serialize($backup);$backup=unserialize($blob,['allowed_classes'=>false]);
 checkRestore453('binary-safe backup roundtrip',is_array($backup)&&count($backup)===count($before));
 $source->exec('CREATE DATABASE '.ident453($targetName).' CHARACTER SET utf8mb4');$created=true;
 $dsn=str_replace('dbname=aivisiory_integration_test','dbname='.$targetName,(string)getenv('AIVISIORY_DSN'));
 $target=new PDO($dsn,getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $target->exec('SET FOREIGN_KEY_CHECKS=0');
 foreach($backup as $table=>$data)$target->exec($data['ddl']);
 foreach($backup as $table=>$data)foreach($data['rows'] as $row){$sql='INSERT INTO '.ident453($table).' ('.implode(',',array_map('ident453',array_keys($row))).') VALUES('.implode(',',array_fill(0,count($row),'?')).')';$target->prepare($sql)->execute(array_values($row));}
 $target->exec('SET FOREIGN_KEY_CHECKS=1');
 checkRestore453('all tables and row hashes recovered',snapshot453($target)===$before);
 checkRestore453('source unchanged',snapshot453($source)===$before);
 // Check restored FK enforcement and monetary constraints, not merely row equality.
 try{$target->exec("INSERT INTO wallet_topups(wallet_id,idempotency_key,amount_cents) VALUES(18446744073709551615,'restore-invalid-key',1000)");$denied=false;}catch(PDOException){$denied=true;}
 checkRestore453('restored foreign keys enforced',$denied);
 $wallet=$target->query('SELECT id FROM wallet_accounts LIMIT 1')->fetchColumn();
 if($wallet){try{$target->prepare('INSERT INTO wallet_topups(wallet_id,idempotency_key,amount_cents) VALUES(?,?,?)')->execute([$wallet,'restore-invalid-amount',999]);$denied=false;}catch(PDOException){$denied=true;}checkRestore453('restored minimum amount enforced',$denied);}
}finally{
 if($source->inTransaction())$source->rollBack();
 if($created)$source->exec('DROP DATABASE '.ident453($targetName));
 if($probe)$source->exec('DROP TABLE _aiv_restore_probe');
}
echo json_encode(['scope'=>'Disposable PDO snapshot/restore, not mysqldump, production MySQL or offsite recovery','tables'=>count($before),'cases'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
