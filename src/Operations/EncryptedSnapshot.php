<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
/** Bounded encrypted logical MySQL snapshot. Operator CLI only; no HTTP restore. */
final class EncryptedSnapshot {
 public const MAX_BYTES=67108864;
 private static function ident(string $name):string {if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new \InvalidArgumentException('INVALID_SQL_IDENTIFIER');return '`'.$name.'`';}
 public static function export(\PDO $db,string $path,string $key):array {
  if(strlen($key)!==32||$db->inTransaction()||$db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \InvalidArgumentException('INVALID_BACKUP_CONFIG');
  $parent=realpath(dirname($path));$public=realpath(__DIR__.'/../../public');if(!$parent||$parent===$public||str_starts_with($parent,$public.DIRECTORY_SEPARATOR)||file_exists($path))throw new \InvalidArgumentException('PRIVATE_NEW_BACKUP_PATH_REQUIRED');
  $tables=[];$bytes=0;$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$db->beginTransaction();
  try{foreach($db->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table){$id=self::ident($table);$ddl=$db->query('SHOW CREATE TABLE '.$id)->fetch(\PDO::FETCH_NUM)[1];$rows=[];$query=$db->query('SELECT * FROM '.$id);while($row=$query->fetch(\PDO::FETCH_ASSOC)){foreach($row as &$v)$v=$v===null?null:base64_encode((string)$v);unset($v);$encoded=json_encode($row,JSON_THROW_ON_ERROR);$bytes+=strlen($encoded);if($bytes>self::MAX_BYTES)throw new \LengthException('BACKUP_TOO_LARGE');$rows[]=$row;}$tables[$table]=['ddl'=>$ddl,'rows'=>$rows];}$db->commit();}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  $plain=json_encode(['format'=>'aivisiory-logical-v516','created_at'=>gmdate('c'),'tables'=>$tables],JSON_THROW_ON_ERROR);if(strlen($plain)>self::MAX_BYTES)throw new \LengthException('BACKUP_TOO_LARGE');
  $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'AIVisiory-v516',16);if(!is_string($cipher))throw new \RuntimeException('BACKUP_ENCRYPTION_FAILED');$blob="AIV516\0".$iv.$tag.$cipher;
  $f=fopen($path,'x');if(!$f)throw new \RuntimeException('BACKUP_CREATE_FAILED');chmod($path,0600);try{if(fwrite($f,$blob)!==strlen($blob))throw new \RuntimeException('BACKUP_WRITE_FAILED');}finally{fclose($f);}
  return ['tables'=>count($tables),'bytes'=>strlen($blob),'sha256'=>hash('sha256',$blob),'encrypted'=>true];
 }
 public static function read(string $path,string $key):array {
  if(strlen($key)!==32||!is_file($path)||filesize($path)>self::MAX_BYTES+1024)throw new \InvalidArgumentException('INVALID_BACKUP');$blob=file_get_contents($path);
  if(!is_string($blob)||strlen($blob)<35||substr($blob,0,7)!=="AIV516\0")throw new \InvalidArgumentException('INVALID_BACKUP');
  $plain=openssl_decrypt(substr($blob,35),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($blob,7,12),substr($blob,19,16),'AIVisiory-v516');if(!is_string($plain))throw new \DomainException('BACKUP_AUTHENTICATION_FAILED');
  $data=json_decode($plain,true,16,JSON_THROW_ON_ERROR);if(($data['format']??null)!=='aivisiory-logical-v516'||!is_array($data['tables']??null))throw new \DomainException('INVALID_BACKUP_FORMAT');return $data;
 }
 /** Creates a fresh isolated schema; never overwrites an existing schema. Connector is operator-owned. */
 public static function restore(\PDO $server,callable $connector,string $name,string $path,string $key):array {
  if(!preg_match('/^aivisiory_restore_[a-f0-9]{12}$/D',$name))throw new \InvalidArgumentException('ISOLATED_RESTORE_NAME_REQUIRED');$data=self::read($path,$key);$q=$server->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$name]);if($q->fetchColumn())throw new \DomainException('REFUSE_EXISTING_RESTORE_SCHEMA');
  $server->exec('CREATE DATABASE '.self::ident($name).' CHARACTER SET utf8mb4');
  try{$db=$connector($name);if(!$db instanceof \PDO||$db->query('SELECT DATABASE()')->fetchColumn()!==$name)throw new \DomainException('RESTORE_SCOPE_MISMATCH');$db->exec('SET FOREIGN_KEY_CHECKS=0');
   foreach($data['tables'] as $table=>$snapshot){self::ident($table);if(!is_string($snapshot['ddl']??null)||!str_starts_with($snapshot['ddl'],'CREATE TABLE `'.$table.'`'))throw new \DomainException('INVALID_BACKUP_DDL');$db->exec($snapshot['ddl']);}
   $count=0;foreach($data['tables'] as $table=>$snapshot)foreach($snapshot['rows'] as $row){$names=array_keys($row);$values=[];foreach($row as $v){$decoded=$v===null?null:base64_decode($v,true);if($v!==null&&$decoded===false)throw new \DomainException('INVALID_BACKUP_ROW');$values[]=$decoded;}$q=$db->prepare('INSERT INTO '.self::ident($table).'('.implode(',',array_map([self::class,'ident'],$names)).') VALUES('.implode(',',array_fill(0,count($names),'?')).')');$q->execute($values);$count++;}
   $db->exec('SET FOREIGN_KEY_CHECKS=1');return ['database'=>$name,'tables'=>count($data['tables']),'rows'=>$count];
  }catch(\Throwable $e){$server->exec('DROP DATABASE '.self::ident($name));throw $e;}
 }
}
