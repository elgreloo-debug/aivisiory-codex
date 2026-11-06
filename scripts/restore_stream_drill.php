<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Operations/StreamSnapshot.php';require_once __DIR__.'/../src/Operations/PrivateOperationsPath.php';
use AIVisiory\Operations\{StreamSnapshot as S,PrivateOperationsPath as P};
$receipt=null;$server=null;$owned=false;$name=null;$record=[];
$save=static function(array $r)use(&$receipt):void{if(!is_resource($receipt))return;$json=json_encode($r,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";rewind($receipt);if(!ftruncate($receipt,0)||fwrite($receipt,$json)!==strlen($json)||!fflush($receipt)||(function_exists('fsync')&&!fsync($receipt)))throw new RuntimeException('RESTORE_RECEIPT_WRITE_FAILED');};
try{
 $o=getopt('',['archive:','receipt:','cleanup']);if($argc!==4||count($o)!==3||!isset($o['archive'],$o['receipt'])||!array_key_exists('cleanup',$o)||!is_string($o['archive'])||!is_string($o['receipt']))throw new InvalidArgumentException('RESTORE_DRILL_ARGUMENTS');
 P::file($o['receipt']);if(file_exists($o['receipt']))throw new InvalidArgumentException('REFUSE_EXISTING_RESTORE_RECEIPT');
 $key=base64_decode((string)getenv('AIVISIORY_BACKUP_KEY'),true);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('BACKUP_KEY_REQUIRED');$verified=S::verify($o['archive'],$key);$hash=hash_file('sha256',$o['archive']);
 $dsn=(string)getenv('AIVISIORY_DSN');if(!preg_match('/(?:^|;)dbname=[a-zA-Z0-9_]+(?:;|$)/',substr($dsn,6)))throw new RuntimeException('MYSQL_DSN_REQUIRED');
 $server=AIVisiory\Infrastructure\Db::connect();$connector=static fn(string $n):PDO=>new PDO(preg_replace('/dbname=[a-zA-Z0-9_]+/','dbname='.$n,$dsn,1),getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $name='aivisiory_restore_'.bin2hex(random_bytes(6));$receipt=fopen($o['receipt'],'xb');if(!$receipt)throw new RuntimeException('RESTORE_RECEIPT_WRITE_FAILED');chmod($o['receipt'],0600);$record=['status'=>'RUNNING','database'=>$name,'archive_sha256'=>$hash,'authenticated_before_ddl'=>true,'cleanup'=>false];$save($record);
 $restored=S::restore($server,$connector,$name,$o['archive'],$key);$owned=true;if(!hash_equals($hash,hash_file('sha256',$o['archive']))||!$restored['row_content_verified']||$restored['tables']!==$verified['tables']||$restored['rows']!==$verified['rows'])throw new RuntimeException('RESTORE_DRILL_VERIFICATION_FAILED');
 // Name is generated here and ownership is set only after a successful isolated restore.
 $server->exec('DROP DATABASE `'.$name.'`');$owned=false;$q=$server->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$name]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('RESTORE_CLEANUP_FAILED');
 $record=array_replace($record,['status'=>'PASS','row_content_verified'=>true,'tables'=>$restored['tables'],'rows'=>$restored['rows'],'cleanup'=>true,'completed_at'=>gmdate('c')]);$save($record);echo json_encode($record,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){
 if($owned&&$server instanceof PDO){try{$server->exec('DROP DATABASE `'.$name.'`');$owned=false;}catch(Throwable $ignored){}}
 $code=preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'RESTORE_DRILL_FAILED';$clean=false;if($server instanceof PDO&&$name!==null){try{$q=$server->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$name]);$clean=(int)$q->fetchColumn()===0;}catch(Throwable $ignored){}}if(is_resource($receipt)){try{$save(array_replace($record,['status'=>'FAILED','error'=>$code,'cleanup'=>$clean]));}catch(Throwable $ignored){}}
 fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{if(is_resource($receipt))fclose($receipt);}
