<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Operations/BackupArguments.php';require_once __DIR__.'/../src/Operations/BackupRotation.php';
if($argc<3||$argc>4||!in_array($argv[1],['rotate','verify'],true)){fwrite(STDERR,"Usage: php scripts/backup_schedule.php rotate|verify PRIVATE_DIRECTORY [KEEP=7]\n");exit(2);}
try{if($argv[1]==='verify'&&$argc!==3)throw new InvalidArgumentException('INVALID_ARGUMENTS');$keep=\AIVisiory\Operations\BackupArguments::keep($argv[3]??'7');$key=base64_decode((string)getenv('AIVISIORY_BACKUP_KEY'),true);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('BACKUP_KEY_REQUIRED');$result=$argv[1]==='rotate'?\AIVisiory\Operations\BackupRotation::run(\AIVisiory\Infrastructure\Db::connect(),$argv[2],$key,$keep):\AIVisiory\Operations\BackupRotation::verifyDirectory($argv[2],$key);echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;exit(($result['ok']??true)?0:1);}catch(Throwable $e){fwrite(STDERR,"BACKUP_SCHEDULE_FAILED\n");exit(1);}
