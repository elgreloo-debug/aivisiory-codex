<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
use AIVisiory\Infrastructure\Db;
$dsn=(string)getenv('AIVISIORY_DSN');
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||
 !preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn))exit(77);
require_once __DIR__.'/../../src/Operations/StreamSnapshot.php';
use AIVisiory\Operations\StreamSnapshot;
$db=Db::connect();
$name='aivisiory_restore_'.bin2hex(random_bytes(6));
$dir=sys_get_temp_dir().'/'.$name;
if(!mkdir($dir,0700))throw new RuntimeException('PRIVATE_DIR');
$file=$dir.'/snapshot.aivs';
$key=random_bytes(32);
$created=false;
try{
 $export=StreamSnapshot::export($db,$file,$key);
 $connect=static function(string $schema)use($dsn,$name):PDO{
  if($schema!==$name)throw new LogicException('RESTORE_SCOPE');
  return new PDO(str_replace('dbname=aivisiory_integration_test;','dbname='.$schema.';',$dsn),
    getenv('AIVISIORY_DB_USER'),getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 };
 $restored=StreamSnapshot::restore($db,$connect,$name,$file,$key);
 $created=true;
 if(!$restored['row_content_verified']||$restored['tables']!==$export['tables']||$restored['rows']!==$export['rows'])throw new LogicException('RESTORE_MISMATCH');
 try{StreamSnapshot::restore($db,$connect,$name,$file,$key);throw new LogicException('OVERWRITE');}
 catch(DomainException $e){if($e->getMessage()!=='REFUSE_EXISTING_RESTORE_SCHEMA')throw $e;}
 $fp=fopen($file,'r+b');fseek($fp,-1,SEEK_END);$last=ord(fread($fp,1));fseek($fp,-1,SEEK_END);fwrite($fp,chr($last^1));fclose($fp);
 try{StreamSnapshot::verify($file,$key);throw new LogicException('DAMAGED_FILE_ACCEPTED');}
 catch(DomainException $e){if($e->getMessage()!=="BACKUP_AUTHENTICATION_FAILED")throw $e;echo 'Rejected altered archive: '.$e->getMessage().PHP_EOL;}
 echo 'PASS encrypted snapshot and isolated restore: '.$restored['tables'].' tables, '.$restored['rows']." rows\n";
}finally{
 if($created)$db->exec('DROP DATABASE `'.$name.'`');
 if(is_file($file))unlink($file);
 rmdir($dir);
}
