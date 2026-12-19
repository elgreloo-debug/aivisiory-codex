<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
use AIVisiory\Infrastructure\Db;
$dsn=(string)getenv('AIVISIORY_DSN');
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!=='YES'||!preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn))exit(77);
$db=Db::connect();$created=false;$out=__DIR__.'/../../verification/v513/schema';if(!is_dir($out))mkdir($out,0775,true);
try{
 if($db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='aivisiory_integration_restore_test'")->fetchColumn())throw new RuntimeException('REFUSE_EXISTING_TARGET');
 $db->exec('CREATE DATABASE aivisiory_integration_restore_test CHARACTER SET utf8mb4');$created=true;
 putenv('AIVISIORY_DSN='.str_replace('dbname=aivisiory_integration_test;','dbname=aivisiory_integration_restore_test;',$dsn));
 $files=array_map('basename',glob(__DIR__.'/../../sql/[0-9][0-9][0-9]_*.sql'));
 $numbers=array_map(static fn($file)=>(int)substr($file,0,3),$files);
 if($numbers!==array_values(array_diff(range(1,max(60,...$numbers)),range(33,38))))throw new RuntimeException('MIGRATION_SEQUENCE');
 foreach(['clean-apply'=>'--apply','repeat'=>'--apply','status'=>'--status'] as $name=>$arg){
  $cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../../scripts/migrate.php').' '.$arg;
  $lines=[];exec($cmd.' 2>&1',$lines,$code);
  file_put_contents($out.'/'.$name.'.log',implode("\n",$lines)."\n");
  if($code!==0)throw new RuntimeException('MIGRATION_'.$name);
  if($name==='status')continue;
  $prefix=$name==='clean-apply'?'APPLIED ':'SKIP ';
  $expected=array_map(static fn($f)=>$prefix.$f,$files);
  if(array_values(preg_grep('/^(APPLIED|SKIP) /',$lines))!==$expected)throw new RuntimeException('MIGRATION_MISMATCH_'.$name);
 }
 $s=Db::connect();$tables=$s->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 $constraints=$s->query("SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME")->fetchAll(PDO::FETCH_ASSOC);
 $indexes=$s->query("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
 $fks=array_filter($constraints,static fn($x)=>$x['CONSTRAINT_TYPE']==='FOREIGN KEY');
 if(count($tables)<30||count($fks)<10)throw new RuntimeException('SCHEMA_INCOMPLETE');
 $result=['scope'=>'Actual clean disposable MySQL migration apply/repeat and schema metadata','server_version'=>$s->query('SELECT VERSION()')->fetchColumn(),'server_vendor'=>$s->query('SELECT @@version_comment')->fetchColumn(),'pdo_driver'=>$s->getAttribute(PDO::ATTR_DRIVER_NAME),'pdo_client'=>$s->getAttribute(PDO::ATTR_CLIENT_VERSION),'migrations'=>count($files),'tables'=>$tables,'constraints'=>$constraints,'indexes'=>$indexes,'preserved_gap_not_fabricated'=>[33,34,35,36,37,38]];
 file_put_contents($out.'/schema.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode(['status'=>'PASS','migrations'=>count($files),'tables'=>count($tables),'foreign_keys'=>count($fks)])."\n";
}finally{putenv('AIVISIORY_DSN='.$dsn);if($created)$db->exec('DROP DATABASE aivisiory_integration_restore_test');}
