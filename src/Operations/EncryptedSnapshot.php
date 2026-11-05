<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/SnapshotDdl.php';require_once __DIR__.'/SnapshotMemoryBudget.php';
/** Bounded encrypted logical MySQL snapshot. Operator CLI only; no HTTP restore. */
final class EncryptedSnapshot {
 public const MAX_BYTES=67108864;
 private static function ident(string $name):string {if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new \InvalidArgumentException('INVALID_SQL_IDENTIFIER');return '`'.$name.'`';}
 private static function verifyRows(\PDO $db,array $tables):void {
  foreach($tables as $table=>$snapshot){$expected=[];
   foreach($snapshot['rows'] as $row){ksort($row,SORT_STRING);$hash=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));$expected[$hash]=($expected[$hash]??0)+1;}
   $query=$db->query('SELECT * FROM '.self::ident($table));while($row=$query->fetch(\PDO::FETCH_ASSOC)){foreach($row as &$v)$v=$v===null?null:base64_encode((string)$v);unset($v);ksort($row,SORT_STRING);$hash=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));if(!isset($expected[$hash]))throw new \DomainException('RESTORE_ROW_VERIFICATION_FAILED');if(--$expected[$hash]===0)unset($expected[$hash]);}
   if($expected)throw new \DomainException('RESTORE_ROW_VERIFICATION_FAILED');
  }
 }
 public static function export(\PDO $db,string $path,#[\SensitiveParameter] string $key):array {
  if(strlen($key)!==32||$db->inTransaction()||$db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \InvalidArgumentException('INVALID_BACKUP_CONFIG');
  $parent=realpath(dirname($path));$public=realpath(__DIR__.'/../../public');if(!$parent||$parent===$public||str_starts_with($parent,$public.DIRECTORY_SEPARATOR)||file_exists($path))throw new \InvalidArgumentException('PRIVATE_NEW_BACKUP_PATH_REQUIRED');
  // Stream JSON rows to a private, byte-capped spool, preserving the legacy archive format.
  $temporary=tempnam($parent,'.aiv-plain-');if($temporary===false)throw new \RuntimeException('BACKUP_SPOOL_UNAVAILABLE');chmod($temporary,0600);$stream=fopen($temporary,'w+b');if(!$stream){unlink($temporary);throw new \RuntimeException('BACKUP_SPOOL_UNAVAILABLE');}
  $bytes=0;$tableCount=0;$buffered=(bool)$db->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);$created=false;
  $write=static function(string $chunk)use($stream,&$bytes):void{$length=strlen($chunk);if($length>self::MAX_BYTES-$bytes)throw new \LengthException('BACKUP_TOO_LARGE');if(fwrite($stream,$chunk)!==$length)throw new \RuntimeException('BACKUP_SPOOL_WRITE_FAILED');$bytes+=$length;};
  try{
   $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$db->beginTransaction();$names=$db->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);$db->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
   $write('{"format":"aivisiory-logical-v516","created_at":'.json_encode(gmdate('c'),JSON_THROW_ON_ERROR).',"tables":{');
   foreach($names as $table){$id=self::ident($table);$ddlQuery=$db->query('SHOW CREATE TABLE '.$id);$ddl=$ddlQuery->fetch(\PDO::FETCH_NUM)[1];$ddlQuery->closeCursor();if($tableCount++)$write(',');$write(json_encode($table,JSON_THROW_ON_ERROR).':{"ddl":'.json_encode($ddl,JSON_THROW_ON_ERROR).',"rows":[');$query=$db->query('SELECT * FROM '.$id);$first=true;
    try{while($row=$query->fetch(\PDO::FETCH_ASSOC)){foreach($row as &$v)$v=$v===null?null:base64_encode((string)$v);unset($v);if(!$first)$write(',');$write(json_encode($row,JSON_THROW_ON_ERROR));$first=false;}}finally{$query->closeCursor();}
    $write(']}');
   }
   $write('}}');$db->commit();$db->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);
   SnapshotMemoryBudget::assertCapacity($bytes);rewind($stream);$plain=stream_get_contents($stream);if(!is_string($plain)||strlen($plain)!==$bytes)throw new \RuntimeException('BACKUP_SPOOL_READ_FAILED');
   $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'AIVisiory-v516',16);unset($plain);if(!is_string($cipher))throw new \RuntimeException('BACKUP_ENCRYPTION_FAILED');
   $file=fopen($path,'x');if(!$file)throw new \RuntimeException('BACKUP_CREATE_FAILED');$created=true;chmod($path,0600);
   try{$header="AIV516\0".$iv.$tag;if(fwrite($file,$header)!==strlen($header)||fwrite($file,$cipher)!==strlen($cipher))throw new \RuntimeException('BACKUP_WRITE_FAILED');}finally{fclose($file);}
   return ['tables'=>$tableCount,'bytes'=>35+strlen($cipher),'sha256'=>hash_file('sha256',$path),'encrypted'=>true];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();if($created&&is_file($path))unlink($path);throw $e;}
  finally{$db->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);fclose($stream);if(is_file($temporary))unlink($temporary);}

 }
 public static function read(string $path,#[\SensitiveParameter] string $key):array {
  if(strlen($key)!==32||!is_file($path)||filesize($path)>self::MAX_BYTES+1024)throw new \InvalidArgumentException('INVALID_BACKUP');SnapshotMemoryBudget::assertCapacity((int)filesize($path),64);$blob=file_get_contents($path);
  if(!is_string($blob)||strlen($blob)<35||substr($blob,0,7)!=="AIV516\0")throw new \InvalidArgumentException('INVALID_BACKUP');
  $plain=openssl_decrypt(substr($blob,35),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($blob,7,12),substr($blob,19,16),'AIVisiory-v516');if(!is_string($plain))throw new \DomainException('BACKUP_AUTHENTICATION_FAILED');
  $data=json_decode($plain,true,16,JSON_THROW_ON_ERROR);if(($data['format']??null)!=='aivisiory-logical-v516'||!is_array($data['tables']??null))throw new \DomainException('INVALID_BACKUP_FORMAT');return $data;
 }
 /** Creates a fresh isolated schema; never overwrites an existing schema. Connector is operator-owned. */
 public static function restore(\PDO $server,callable $connector,string $restoreName,string $path,#[\SensitiveParameter] string $key):array {
  if(!preg_match('/^aivisiory_restore_[a-f0-9]{12}$/D',$restoreName))throw new \InvalidArgumentException('ISOLATED_RESTORE_NAME_REQUIRED');$data=self::read($path,$key);$ddl=[];foreach($data['tables'] as $table=>$snapshot){if(!is_string($snapshot['ddl']??null))throw new \DomainException('INVALID_BACKUP_DDL');$ddl[$table]=SnapshotDdl::validate($table,$snapshot['ddl'],array_keys($data['tables']));}$q=$server->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$restoreName]);if($q->fetchColumn())throw new \DomainException('REFUSE_EXISTING_RESTORE_SCHEMA');
  $server->exec('CREATE DATABASE '.self::ident($restoreName).' CHARACTER SET utf8mb4');
  try{$db=$connector($restoreName);if(!$db instanceof \PDO||$db->query('SELECT DATABASE()')->fetchColumn()!==$restoreName)throw new \DomainException('RESTORE_SCOPE_MISMATCH');$db->exec('SET FOREIGN_KEY_CHECKS=0');
   foreach($ddl as $statement)$db->exec($statement);
   // MySQL recomputes STORED/VIRTUAL GENERATED columns. Preserve their
   // expected values in the snapshot, but never explicitly INSERT into them.
   // DEFAULT_GENERATED is a normal default and must not be skipped.
   $generated=[];foreach($data['tables'] as $table=>$snapshot){$q=$db->prepare('SELECT COLUMN_NAME,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);foreach($q as $column)if(in_array(strtoupper($column['EXTRA']),['STORED GENERATED','VIRTUAL GENERATED'],true))$generated[$table][$column['COLUMN_NAME']]=true;}
   $count=0;foreach($data['tables'] as $table=>$snapshot)foreach($snapshot['rows'] as $row){$names=[];$values=[];foreach($row as $columnName=>$v){$decoded=$v===null?null:base64_decode($v,true);if($v!==null&&$decoded===false)throw new \DomainException('INVALID_BACKUP_ROW');if(isset($generated[$table][$columnName]))continue;$names[]=$columnName;$values[]=$decoded;}
$q=$db->prepare('INSERT INTO '.self::ident($table).'('.implode(',',array_map([self::class,'ident'],$names)).') VALUES('.implode(',',array_fill(0,count($names),'?')).')');$q->execute($values);$count++;}
   SnapshotDdl::verifyForeignKeys($db);self::verifyRows($db,$data['tables']);$db->exec('SET FOREIGN_KEY_CHECKS=1');return ['database'=>$restoreName,'tables'=>count($data['tables']),'rows'=>$count];
  }catch(\Throwable $e){$server->exec('DROP DATABASE '.self::ident($restoreName));throw $e;}
 }
}
