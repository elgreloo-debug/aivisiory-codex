<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Operations/EncryptedSnapshot.php';
if($argc!==3){fwrite(STDERR,"Usage: php scripts/restore_snapshot.php PRIVATE_PATH aivisiory_restore_HEX12\n");exit(2);}
try{
 $key=base64_decode((string)getenv('AIVISIORY_BACKUP_KEY'),true);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('BACKUP_KEY_REQUIRED');
 $dsn=(string)getenv('AIVISIORY_DSN');if(!str_starts_with($dsn,'mysql:')||!preg_match('/(?:^|;)dbname=[a-zA-Z0-9_]+(?:;|$)/',substr($dsn,6)))throw new RuntimeException('MYSQL_DSN_REQUIRED');
 $connector=static function(string $name)use($dsn):PDO{$target=preg_replace('/dbname=[a-zA-Z0-9_]+/','dbname='.$name,$dsn,1);return new PDO($target,getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);};
 $result=\AIVisiory\Operations\EncryptedSnapshot::restore(\AIVisiory\Infrastructure\Db::connect(),$connector,$argv[2],$argv[1],$key);echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"ISOLATED_RESTORE_FAILED\n");exit(1);}
