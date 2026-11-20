<?php
declare(strict_types=1);
namespace AIVisiory\Infrastructure;
/** Never repairs a mismatching hash; legacy initialization is explicit and labelled. */
final class MigrationIntegrity {
 public static function inspect(\PDO $db,array $files):array {
  $sources=[];foreach($files as $file){
   if(!is_string($file)||!is_file($file)||!is_readable($file))throw new \RuntimeException('MIGRATION_SOURCE_UNREADABLE');
   $name=basename($file);if(isset($sources[$name]))throw new \RuntimeException('MIGRATION_DUPLICATE_FILENAME');
   $hash=hash_file('sha256',$file);if(!is_string($hash))throw new \RuntimeException('MIGRATION_SOURCE_UNREADABLE');
   $sources[$name]=$hash;
  }
  $applied=$db->query('SELECT filename FROM schema_migrations ORDER BY filename')->fetchAll(\PDO::FETCH_COLUMN);
  $exists=(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migration_integrity'")->fetchColumn()>0;
  $rows=$exists?$db->query('SELECT filename,sha256 FROM schema_migration_integrity')->fetchAll(\PDO::FETCH_KEY_PAIR):[];$missing=[];$changed=[];$unknown=[];
  foreach($applied as $name){if(!isset($sources[$name]))$unknown[]=$name;elseif(!isset($rows[$name]))$missing[]=$name;elseif(!is_string($rows[$name])||!hash_equals($sources[$name],$rows[$name]))$changed[]=$name;}
  foreach($rows as $name=>$hash)if(!in_array($name,$applied,true))$unknown[]=$name;
  return ['initialized'=>$exists,'applied'=>count($applied),'missing'=>$missing,'changed'=>$changed,'unknown'=>array_values(array_unique($unknown))];
 }
 public static function assertUnchanged(array $state):void {if($state['changed']||$state['unknown'])throw new \RuntimeException('MIGRATION_CONTENT_MISMATCH');}
 public static function recordMissing(\PDO $db,array $files,array $newNames,bool $baseline):array {
  $state=self::inspect($db,$files);self::assertUnchanged($state);if(!$state['initialized'])return $state;
  $map=[];foreach($files as $file)$map[basename($file)]=$file;
  $expected=[];foreach($state['missing'] as $name){
   $file=$map[$name]??null;
   if(!is_string($file)||!is_file($file)||!is_readable($file))throw new \RuntimeException('MIGRATION_SOURCE_UNREADABLE');
   $hash=hash_file('sha256',$file);
   if(!is_string($hash))throw new \RuntimeException('MIGRATION_SOURCE_UNREADABLE');
   $expected[$name]=$hash;
  }
  foreach($state['missing'] as $name)if(!in_array($name,$newNames,true)&&!$baseline)throw new \RuntimeException('MIGRATION_INTEGRITY_BASELINE_REQUIRED');
  $owns=!$db->inTransaction();if($owns)$db->beginTransaction();
  try{$q=$db->prepare('INSERT INTO schema_migration_integrity(filename,sha256,origin) VALUES(?,?,?)');foreach($state['missing'] as $name){
   $current=hash_file('sha256',$map[$name]);
   if(!is_string($current)||!hash_equals($expected[$name],$current))throw new \RuntimeException('MIGRATION_SOURCE_CHANGED');
   $q->execute([$name,$current,in_array($name,$newNames,true)?'APPLIED_WITH_HASH':'LEGACY_BASELINE']);
  }if($owns)$db->commit();}catch(\Throwable $e){if($owns&&$db->inTransaction())$db->rollBack();throw $e;}
  return self::inspect($db,$files);
 }
}
