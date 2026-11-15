<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Operations/OperationsConfig.php';
if($argc!==2){fwrite(STDERR,"Usage: php scripts/operations_quiesce.php PRIVATE_CONFIG\n");exit(2);}
try{
 $config=AIVisiory\Operations\OperationsConfig::load($argv[1]);
 $lock=fopen($config['state_file'].'.lock','c');
 if($lock)chmod($config['state_file'].'.lock',0600);
 if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('SCHEDULE_BUSY');
 $state=json_decode((string)@file_get_contents($config['state_file']),true,32,JSON_THROW_ON_ERROR);
 if(($state['version']??null)!==1||!is_array($state['tasks']??null))throw new RuntimeException('INVALID_SCHEDULE_STATE');
 foreach($state['tasks'] as $task)if(in_array($task['state']??null,['RUNNING','NEEDS_REVIEW'],true))throw new RuntimeException('SCHEDULE_REQUIRES_REVIEW');
 // Keep the real scheduler lock until the operator stops the container, or 30 s expires.
 echo "SCHEDULE_QUIESCED\n";flush();sleep(30);
 flock($lock,LOCK_UN);fclose($lock);fwrite(STDERR,"QUIESCE_WINDOW_EXPIRED\n");exit(1);
}catch(Throwable $e){fwrite(STDERR,"SCHEDULE_NOT_QUIESCED\n");exit(2);}
