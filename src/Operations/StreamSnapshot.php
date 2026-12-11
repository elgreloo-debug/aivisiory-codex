<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/SnapshotDdl.php';

/** Authenticated record stream. Never stages plaintext or restores over an existing schema. */
final class StreamSnapshot {
 public const MAGIC="AIVSS1\0",MAX_BYTES=1073741824,MAX_RECORD=9437184,MAX_ROWS=10000000,MAX_TABLES=512;
 private static function ready(#[\SensitiveParameter] string $key):void{
  if(!function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push'))throw new \RuntimeException('SODIUM_SECRETSTREAM_REQUIRED');
  if(strlen($key)!==32)throw new \InvalidArgumentException('INVALID_BACKUP_KEY');
 }
 private static function ident(string $name):string{if(!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$name))throw new \DomainException('INVALID_SQL_IDENTIFIER');return '`'.$name.'`';}
 // Row digests keep the original JSON encoding for existing archives.
 private static function json(mixed $v,int $flags=0):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION|$flags);}
 private static function path(string $path,bool $new):void{
  $parent=realpath(dirname($path));$public=realpath(__DIR__.'/../../public');
  if(!$parent||(fileperms($parent)&0077)!==0||$parent===$public||str_starts_with($parent,$public.DIRECTORY_SEPARATOR)||is_link($path)||($new?file_exists($path):!is_file($path)))throw new \InvalidArgumentException('PRIVATE_BACKUP_PATH_REQUIRED');
 }
 private static function write($file,string $data,int &$bytes):void{
  $length=strlen($data);if($length>self::MAX_BYTES-$bytes)throw new \LengthException('STREAM_BACKUP_TOO_LARGE');
  for($at=0;$at<$length;){$n=fwrite($file,substr($data,$at));if($n===false||$n===0)throw new \RuntimeException('BACKUP_WRITE_FAILED');$at+=$n;}$bytes+=$length;
 }
 private static function exact($file,int $length):string{
  $result='';while(strlen($result)<$length){$part=fread($file,$length-strlen($result));if($part===false||$part==='')throw new \DomainException('TRUNCATED_STREAM_BACKUP');$result.=$part;}return $result;
 }
 /** Order-independent256-bit sum plus row count; unlike XOR, duplicate rows are preserved. */
 private static function rowHash(string &$sum,array $row):void{
  ksort($row,SORT_STRING);$hash=hash('sha256',self::json($row),true);$carry=0;
  for($i=31;$i>=0;$i--){$v=ord($sum[$i])+ord($hash[$i])+$carry;$sum[$i]=chr($v&255);$carry=$v>>8;}
 }
 private static function encoded(array $row):array{foreach($row as &$v)$v=$v===null?null:base64_encode((string)$v);unset($v);return $row;}
 private static function columns(\PDO $db,string $table):array{
  $q=$db->prepare('SELECT COLUMN_NAME,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');$q->execute([$table]);$all=[];$generated=[];
  foreach($q as $r){self::ident($r['COLUMN_NAME']);$all[]=$r['COLUMN_NAME'];if(preg_match('/(?:STORED|VIRTUAL) GENERATED/',strtoupper($r['EXTRA'])))$generated[]=$r['COLUMN_NAME'];}
  if(!$all)throw new \DomainException('INVALID_BACKUP_COLUMNS');return ['columns'=>$all,'generated'=>$generated];
 }
 private static function names(\PDO $db):array{
  $q=$db->query('SELECT TABLE_NAME,ENGINE,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME');$names=[];
  foreach($q as $r){if($r['TABLE_TYPE']!=='BASE TABLE'||$r['ENGINE']!=='InnoDB')throw new \DomainException('UNSUPPORTED_BACKUP_TABLE');self::ident($r['TABLE_NAME']);$names[]=$r['TABLE_NAME'];}
  if(!$names||count($names)>self::MAX_TABLES)throw new \DomainException('BACKUP_TABLE_LIMIT');return $names;
 }
 public static function export(\PDO $db,string $path,#[\SensitiveParameter] string $key):array{
  self::ready($key);self::path($path,true);if($db->inTransaction()||$db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \InvalidArgumentException('INVALID_BACKUP_CONNECTION');
  $unsupported=(int)$db->query('SELECT (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE())+(SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE())+(SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE())')->fetchColumn();if($unsupported)throw new \DomainException('UNSUPPORTED_BACKUP_OBJECT');
  $buffered=(bool)$db->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);$zone=$db->query('SELECT @@session.time_zone')->fetchColumn();$file=null;$created=false;$bytes=0;$total=0;
  try{
   $db->exec("SET SESSION time_zone='+00:00'");$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');$names=self::names($db);$tables=[];
   // Hold metadata locks for all reviewed tables; migrations must not run during an export.
   foreach($names as $name){$q=$db->query('SELECT * FROM '.self::ident($name).' LIMIT 0');$q->closeCursor();}
   foreach($names as $name){$q=$db->query('SHOW CREATE TABLE '.self::ident($name));$ddl=$q->fetch(\PDO::FETCH_NUM)[1];$q->closeCursor();$tables[$name]=['ddl'=>SnapshotDdl::validate($name,$ddl,$names)]+self::columns($db,$name);
    // Reject oversized values on the server before PDO allocates a row. The same
    // consistent snapshot is used below, including generated/invisible columns.
    $overhead=1024;foreach($tables[$name]['columns'] as $column)$overhead+=strlen($column)+16;
    $rawLimit=intdiv((self::MAX_RECORD-$overhead)*3,4);$sizes=array_map(static fn($column)=>'COALESCE(OCTET_LENGTH('.self::ident($column).'),0)',$tables[$name]['columns']);
    $q=$db->query('SELECT 1 FROM '.self::ident($name).' WHERE '.implode('+',$sizes).'>'.$rawLimit.' LIMIT 1');$oversized=$q->fetchColumn();$q->closeCursor();if($oversized!==false)throw new \LengthException('BACKUP_RECORD_LIMIT');
   }
   $file=fopen($path,'xb');if(!$file)throw new \RuntimeException('BACKUP_CREATE_FAILED');$created=true;chmod($path,0600);[$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);self::write($file,self::MAGIC.$header,$bytes);
   $emit=static function(array $record,bool $final=false)use($file,&$state,&$bytes):void{
    // A 6 MiB report needs 8 MiB after base64, plus metadata and framing.
    $plain=self::json($record,JSON_UNESCAPED_SLASHES);if(strlen($plain)>self::MAX_RECORD)throw new \LengthException('BACKUP_RECORD_LIMIT');$tag=$final?SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL:SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
    $cipher=sodium_crypto_secretstream_xchacha20poly1305_push($state,$plain,self::MAGIC,$tag);self::write($file,pack('N',strlen($cipher)).$cipher,$bytes);
   };
   $emit(['kind'=>'manifest','format'=>'aivisiory-stream-v1','created_at'=>gmdate('c'),'tables'=>$tables]);$db->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
   foreach($tables as $name=>$descriptor){$sum=str_repeat("\0",32);$count=0;$q=$db->query('SELECT '.implode(',',array_map([self::class,'ident'],$descriptor['columns'])).' FROM '.self::ident($name));
    try{while($row=$q->fetch(\PDO::FETCH_ASSOC)){if(++$total>self::MAX_ROWS)throw new \LengthException('BACKUP_ROW_LIMIT');$row=self::encoded($row);self::rowHash($sum,$row);$emit(['kind'=>'row','table'=>$name,'values'=>$row]);$count++;}}finally{$q->closeCursor();}
    $emit(['kind'=>'table_end','table'=>$name,'rows'=>$count,'digest'=>bin2hex($sum)]);
   }
   if(self::names($db)!==$names)throw new \DomainException('BACKUP_SCHEMA_CHANGED');$emit(['kind'=>'end','tables'=>count($tables),'rows'=>$total],true);$db->commit();fflush($file);if(function_exists('fsync')&&!fsync($file))throw new \RuntimeException('BACKUP_SYNC_FAILED');fclose($file);$file=null;
   $checked=self::verify($path,$key);return ['format'=>'aivisiory-stream-v1','tables'=>$checked['tables'],'rows'=>$checked['rows'],'bytes'=>$bytes,'sha256'=>hash_file('sha256',$path),'encrypted'=>true,'verified'=>true];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();if(is_resource($file))fclose($file);if($created&&is_file($path))unlink($path);throw $e;}
  finally{$db->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);$db->prepare('SET SESSION time_zone=?')->execute([$zone]);}
 }
 /** Authenticate and validate every record, ordering and final marker with bounded memory. */
 private static function walk($file,#[\SensitiveParameter] string $key,?callable $consume=null):array{
  rewind($file);$stats=fstat($file);if(!$stats||$stats['size']>self::MAX_BYTES)throw new \DomainException('INVALID_STREAM_BACKUP');
  if(self::exact($file,strlen(self::MAGIC))!==self::MAGIC)throw new \DomainException('INVALID_STREAM_BACKUP');$state=sodium_crypto_secretstream_xchacha20poly1305_init_pull(self::exact($file,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES),$key);
  $manifest=null;$names=[];$tableAt=0;$tableRows=0;$total=0;$sum=str_repeat("\0",32);$digests=[];$bytes=31;
  for(;;){
   $length=unpack('N',self::exact($file,4))[1];if($length<SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES||$length>self::MAX_RECORD+SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES||$bytes+4+$length>self::MAX_BYTES)throw new \DomainException('BACKUP_RECORD_LIMIT');$bytes+=4+$length;
   $pulled=sodium_crypto_secretstream_xchacha20poly1305_pull($state,self::exact($file,$length),self::MAGIC);if($pulled===false)throw new \DomainException('BACKUP_AUTHENTICATION_FAILED');[$plain,$tag]=$pulled;
   $r=json_decode($plain,true,16,JSON_THROW_ON_ERROR);if(!is_array($r)||array_is_list($r))throw new \DomainException('INVALID_BACKUP_RECORD');$kind=$r['kind']??null;
   if($kind==='end'){
    if($tag!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL||!$manifest||$tableAt!==count($names)||($r['tables']??null)!==count($names)||($r['rows']??null)!==$total||fread($file,1)!=='')throw new \DomainException('INVALID_BACKUP_FINAL');
    if($consume)$consume($r);return ['manifest'=>$manifest,'tables'=>count($names),'rows'=>$total,'table_digests'=>$digests];
   }
   if($tag!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE)throw new \DomainException('INVALID_BACKUP_TAG');
   if($manifest===null){
    if($kind!=='manifest'||($r['format']??null)!=='aivisiory-stream-v1'||!is_array($r['tables']??null)||count($r['tables'])<1||count($r['tables'])>self::MAX_TABLES)throw new \DomainException('INVALID_BACKUP_MANIFEST');$names=array_keys($r['tables']);
    foreach($r['tables'] as $table=>$d){self::ident($table);if(!is_array($d)||!is_string($d['ddl']??null)||!is_array($d['columns']??null)||!array_is_list($d['columns'])||!$d['columns']||count($d['columns'])>1024||count(array_unique($d['columns']))!==count($d['columns'])||!is_array($d['generated']??null)||!array_is_list($d['generated'])||array_diff($d['generated'],$d['columns']))throw new \DomainException('INVALID_BACKUP_COLUMNS');foreach($d['columns'] as $column)self::ident($column);SnapshotDdl::validate($table,$d['ddl'],$names);}
    $manifest=$r;if($consume)$consume($r);continue;
   }
   $current=$names[$tableAt]??null;if(($r['table']??null)!==$current)throw new \DomainException('INVALID_BACKUP_TABLE_ORDER');
   if($kind==='row'){
    $row=$r['values']??null;$columns=$manifest['tables'][$current]['columns'];if(!is_array($row)||count($row)!==count($columns)||array_diff(array_keys($row),$columns))throw new \DomainException('INVALID_BACKUP_ROW');
    foreach($row as $v)if($v!==null&&(!is_string($v)||($decoded=base64_decode($v,true))===false||base64_encode($decoded)!==$v))throw new \DomainException('INVALID_BACKUP_ROW');
    if(++$total>self::MAX_ROWS)throw new \DomainException('BACKUP_ROW_LIMIT');$tableRows++;self::rowHash($sum,$row);
   }elseif($kind==='table_end'){
    if(($r['rows']??null)!==$tableRows||($r['digest']??null)!==bin2hex($sum))throw new \DomainException('BACKUP_ROW_DIGEST_MISMATCH');$digests[$current]=['rows'=>$tableRows,'digest'=>bin2hex($sum)];$tableAt++;$tableRows=0;$sum=str_repeat("\0",32);
   }else throw new \DomainException('INVALID_BACKUP_RECORD');
   if($consume)$consume($r);
  }
 }
 public static function verify(string $path,#[\SensitiveParameter] string $key):array{
  self::ready($key);self::path($path,false);$file=fopen($path,'rb');if(!$file)throw new \RuntimeException('BACKUP_READ_FAILED');try{$r=self::walk($file,$key);unset($r['manifest']);return $r+['authenticated'=>true,'format'=>'aivisiory-stream-v1'];}finally{fclose($file);}
 }
 public static function restore(\PDO $server,callable $connector,string $name,string $path,#[\SensitiveParameter] string $key):array{
  self::ready($key);self::path($path,false);if(!preg_match('/^aivisiory_restore_[a-f0-9]{12}$/D',$name)||$server->inTransaction())throw new \InvalidArgumentException('ISOLATED_RESTORE_NAME_REQUIRED');
  $file=fopen($path,'rb');if(!$file)throw new \RuntimeException('BACKUP_READ_FAILED');$created=false;$db=null;$oldForeign=null;
  try{
   // First full pass authenticates before CREATE DATABASE/DDL. Second pass uses the same open file.
   $verified=self::walk($file,$key);$q=$server->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$name]);if($q->fetchColumn())throw new \DomainException('REFUSE_EXISTING_RESTORE_SCHEMA');$server->exec('CREATE DATABASE '.self::ident($name).' CHARACTER SET utf8mb4');$created=true;
   $db=$connector($name);if(!$db instanceof \PDO||$db->query('SELECT DATABASE()')->fetchColumn()!==$name)throw new \DomainException('RESTORE_SCOPE_MISMATCH');$oldForeign=(int)$db->query('SELECT @@foreign_key_checks')->fetchColumn();$db->exec("SET time_zone='+00:00'");$mode=$db->query('SELECT @@session.sql_mode')->fetchColumn();if(!in_array('NO_AUTO_VALUE_ON_ZERO',explode(',',$mode),true))$db->prepare('SET SESSION sql_mode=?')->execute([$mode.',NO_AUTO_VALUE_ON_ZERO']);$db->exec('SET FOREIGN_KEY_CHECKS=0');
   foreach($verified['manifest']['tables'] as $table=>$d){$db->exec($d['ddl']);$actual=self::columns($db,$table);if($actual!==array_intersect_key($d,array_flip(['columns','generated'])))throw new \DomainException('RESTORE_COLUMN_MISMATCH');}
   $table=null;$columns=[];$params=[];$tuples=[];$batchBytes=0;
   $flush=static function()use($db,&$table,&$columns,&$params,&$tuples,&$batchBytes):void{if(!$tuples)return;$sql='INSERT INTO '.self::ident($table).'('.implode(',',array_map([self::class,'ident'],$columns)).') VALUES'.implode(',',$tuples);$db->prepare($sql)->execute($params);$params=[];$tuples=[];$batchBytes=0;};
   $consume=static function(array $r)use($db,$verified,&$table,&$columns,&$params,&$tuples,&$batchBytes,$flush):void{
    if($r['kind']==='table_end'||$r['kind']==='end'){$flush();return;}if($r['kind']!=='row')return;$name=$r['table'];if($table!==$name){$flush();$table=$name;$d=$verified['manifest']['tables'][$name];$columns=array_values(array_diff($d['columns'],$d['generated']));}
    $values=[];$bytes=0;foreach($columns as $column){$v=$r['values'][$column];$decoded=$v===null?null:base64_decode($v,true);$values[]=$decoded;$bytes+=strlen($decoded??'');}if(count($tuples)>=500||$batchBytes+$bytes>1048576)$flush();$tuples[]='('.implode(',',array_fill(0,count($values),'?')).')';array_push($params,...$values);$batchBytes+=$bytes;
   };
   $restored=self::walk($file,$key,$consume);if($restored['table_digests']!==$verified['table_digests'])throw new \DomainException('BACKUP_CHANGED_DURING_RESTORE');SnapshotDdl::verifyForeignKeys($db);
   $buffered=(bool)$db->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);$db->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
   try{foreach($verified['manifest']['tables'] as $table=>$d){$sum=str_repeat("\0",32);$count=0;$q=$db->query('SELECT '.implode(',',array_map([self::class,'ident'],$d['columns'])).' FROM '.self::ident($table));while($row=$q->fetch(\PDO::FETCH_ASSOC)){self::rowHash($sum,self::encoded($row));$count++;}$q->closeCursor();if(['rows'=>$count,'digest'=>bin2hex($sum)]!==$verified['table_digests'][$table])throw new \DomainException('RESTORE_ROW_VERIFICATION_FAILED');}}finally{$db->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);}
   return ['database'=>$name,'tables'=>$verified['tables'],'rows'=>$verified['rows'],'format'=>'aivisiory-stream-v1','row_content_verified'=>true];
  }catch(\Throwable $e){if($created)$server->exec('DROP DATABASE '.self::ident($name));throw $e;}
  finally{fclose($file);if($db instanceof \PDO&&$oldForeign!==null)$db->exec('SET FOREIGN_KEY_CHECKS='.$oldForeign);}
 }
}
