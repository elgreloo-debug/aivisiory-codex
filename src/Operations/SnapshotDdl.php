<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/../SqlMigrationSplitter.php';
use AIVisiory\Infrastructure\SqlMigrationSplitter;
/** Accept the local InnoDB SHOW CREATE TABLE subset, never arbitrary executable SQL. */
final class SnapshotDdl {
 public static function validate(string $table,string $ddl,array $tableNames):string {
  if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table)||!preg_match('/^CREATE TABLE `'.preg_quote($table,'/').'`\s*\(/D',$ddl))throw new \DomainException('INVALID_BACKUP_DDL');
  // Mask string values, preserving quoted identifiers; executable comments and
  // SQL outside a single CREATE TABLE are not part of this snapshot contract.
  $code='';$quote=null;$len=strlen($ddl);
  for($i=0;$i<$len;$i++){$c=$ddl[$i];$next=$ddl[$i+1]??'';
   if($quote!==null){$code.=$quote==='`'?$c:' ';if($c==='\\'&&$next!==''){$code.=$quote==='`'?$next:' ';$i++;continue;}if($c===$quote){if($next===$quote){$code.=$quote==='`'?$next:' ';$i++;}else $quote=null;}continue;}
   if($c==='\''||$c==='"'||$c==='`'){$quote=$c;$code.=$c==='`'?$c:' ';continue;}
   if(($c==='/'&&$next==='*')||$c==='#'||($c==='-'&&$next==='-'&&ctype_space($ddl[$i+2]??' ')))throw new \DomainException('INVALID_BACKUP_DDL');$code.=$c;
  }
  if($quote!==null)throw new \DomainException('INVALID_BACKUP_DDL');
  try{$statements=SqlMigrationSplitter::statements(rtrim($ddl," \t\r\n;").';');}catch(\Throwable $e){throw new \DomainException('INVALID_BACKUP_DDL',0,$e);}
  if(count($statements)!==1)throw new \DomainException('INVALID_BACKUP_DDL');
  preg_match_all('/`(?:``|[^`])*`|[A-Za-z_][A-Za-z0-9_]*|[.=(),]/',$code,$matches);$tokens=$matches[0];$depth=0;$innodb=false;
  foreach($tokens as $i=>$token){if($token==='(')$depth++;elseif($token===')'){if(--$depth<0)throw new \DomainException('INVALID_BACKUP_DDL');}$word=strtoupper($token);if($word==='ENGINE'&&$depth===0){if($innodb||($tokens[$i+1]??null)!=='='||strtoupper($tokens[$i+2]??'')!=='INNODB')throw new \DomainException('INVALID_BACKUP_DDL');$innodb=true;}if(in_array($word,['SELECT','UNION','CONNECTION','DIRECTORY','TABLESPACE','OUTFILE','INFILE','TRIGGER','PROCEDURE','FUNCTION'],true))throw new \DomainException('INVALID_BACKUP_DDL');
   if($token==='.'&&isset($tokens[$i-1],$tokens[$i+1])&&preg_match('/^(?:`|[A-Za-z_])/',$tokens[$i-1])&&preg_match('/^(?:`|[A-Za-z_])/',$tokens[$i+1]))throw new \DomainException('BACKUP_CROSS_SCHEMA_REFERENCE');
   if($word==='REFERENCES'){$parent=str_replace('``','`',trim($tokens[$i+1]??'','`'));if(!in_array($parent,$tableNames,true))throw new \DomainException('BACKUP_EXTERNAL_REFERENCE');}
  }
  if(!$innodb||$depth!==0)throw new \DomainException('INVALID_BACKUP_DDL');return $statements[0];
 }
 public static function verifyForeignKeys(\PDO $db):void {
  $rows=$db->query('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION')->fetchAll(\PDO::FETCH_ASSOC);$keys=[];
  foreach($rows as $r)$keys[$r['TABLE_NAME'].'.'.$r['CONSTRAINT_NAME']][]=$r;
  $ident=static function(string $name):string{if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new \DomainException('INVALID_BACKUP_DDL');return '`'.$name.'`';};
  foreach($keys as $parts){$join=[];$nonnull=[];foreach($parts as $p){$child='c.'.$ident($p['COLUMN_NAME']);$join[]=$child.'=p.'.$ident($p['REFERENCED_COLUMN_NAME']);$nonnull[]=$child.' IS NOT NULL';}$first=$parts[0];$sql='SELECT 1 FROM '.$ident($first['TABLE_NAME']).' c LEFT JOIN '.$ident($first['REFERENCED_TABLE_NAME']).' p ON '.implode(' AND ',$join).' WHERE '.implode(' AND ',$nonnull).' AND p.'.$ident($first['REFERENCED_COLUMN_NAME']).' IS NULL LIMIT 1';if($db->query($sql)->fetchColumn()!==false)throw new \DomainException('RESTORE_FOREIGN_KEY_VIOLATION');}
 }
}
