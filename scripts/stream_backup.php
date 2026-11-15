<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Operations/BackupArguments.php';
require_once __DIR__.'/../src/Operations/StreamSnapshot.php';require_once __DIR__.'/../src/Operations/StreamBackupRotation.php';
use AIVisiory\Operations\StreamSnapshot as S;
try{
 $action=$argv[1]??'';if(!in_array($action,['export','verify','restore','rotate','verify-directory'],true)||($action==='rotate'?($argc<3||$argc>4):$argc!==($action==='restore'?4:3)))throw new InvalidArgumentException('STREAM_BACKUP_ARGUMENTS');
 $keep=$action==='rotate'?AIVisiory\Operations\BackupArguments::keep($argv[3]??'7'):7;
 $key=base64_decode((string)getenv('AIVISIORY_BACKUP_KEY'),true);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('BACKUP_KEY_REQUIRED');
 if($action==='rotate'){$result=AIVisiory\Operations\StreamBackupRotation::run(AIVisiory\Infrastructure\Db::connect(),$argv[2],$key,(int)$keep);}
 elseif($action==='verify-directory')$result=AIVisiory\Operations\StreamBackupRotation::verifyDirectory($argv[2],$key);
 elseif($action==='verify')$result=S::verify($argv[2],$key);
 elseif($action==='export')$result=S::export(AIVisiory\Infrastructure\Db::connect(),$argv[2],$key);
 else{
  $dsn=(string)getenv('AIVISIORY_DSN');if(!preg_match('/(?:^|;)dbname=[a-zA-Z0-9_]+(?:;|$)/',substr($dsn,6)))throw new RuntimeException('MYSQL_DSN_REQUIRED');
  $connector=static function(string $name)use($dsn):PDO{return new PDO(preg_replace('/dbname=[a-zA-Z0-9_]+/','dbname='.$name,$dsn,1),getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);};
  $result=S::restore(AIVisiory\Infrastructure\Db::connect(),$connector,$argv[3],$argv[2],$key);
 }
 echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;if(($result['ok']??true)===false)exit(1);
}catch(Throwable $e){$code=preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'STREAM_BACKUP_FAILED';fwrite(STDERR,$code.PHP_EOL);exit(1);}
