<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Operations/OperationsConfig.php';
require_once __DIR__.'/../src/Operations/ScheduleHealth.php';
try{
 if($argc!==2)throw new RuntimeException('CONFIG_REQUIRED');
 $config=AIVisiory\Operations\OperationsConfig::load($argv[1]);
 $tasks=AIVisiory\Operations\LocalSchedule::validateTasks($config['tasks']);
 if(!($tasks['health']['enabled']??false))throw new RuntimeException('HEALTH_DISABLED');
 $state=json_decode((string)@file_get_contents($config['state_file']),true,32,JSON_THROW_ON_ERROR);
 if(!is_array($state)||!AIVisiory\Operations\ScheduleHealth::ready($state,$tasks,time()))throw new RuntimeException('OPERATIONS_STATE_NOT_READY');
 AIVisiory\Infrastructure\Db::connect()->query('SELECT 1')->fetchColumn();
 echo "OPERATIONS_READY\n";exit(0);
}catch(Throwable $e){fwrite(STDERR,"OPERATIONS_NOT_READY\n");exit(1);}
