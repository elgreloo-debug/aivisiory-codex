<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Operations/EncryptedSnapshot.php';
if($argc!==3||!in_array($argv[1],['export','verify'],true)){fwrite(STDERR,"Usage: php scripts/encrypted_backup.php export|verify PRIVATE_PATH\n");exit(2);}
try{$key=base64_decode((string)getenv('AIVISIORY_BACKUP_KEY'),true);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('BACKUP_KEY_REQUIRED');$result=$argv[1]==='export'?\AIVisiory\Operations\EncryptedSnapshot::export(\AIVisiory\Infrastructure\Db::connect(),$argv[2],$key):['authenticated'=>true,'tables'=>count(\AIVisiory\Operations\EncryptedSnapshot::read($argv[2],$key)['tables'])];echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,"BACKUP_FAILED\n");exit(1);}
