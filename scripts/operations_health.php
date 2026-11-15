<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Operations/OperationsConfig.php';
try{
 if($argc!==2)throw new RuntimeException('CONFIG_REQUIRED');
 $config=AIVisiory\Operations\OperationsConfig::load($argv[1]);
 $tasks=AIVisiory\Operations\LocalSchedule::validateTasks($config['tasks']);
 if(!($tasks['health']['enabled']??false))throw new RuntimeException('HEALTH_DISABLED');
 $state=json_decode((string)@file_get_contents($config['state_file']),true,32,JSON_THROW_ON_ERROR);
 $health=$state['tasks']['health']??[];$completed=$health['completed_at']??null;$now=time();
 if(($state['version']??null)!==1||($health['state']??null)!=='SUCCEEDED'||!is_int($completed)||$completed>$now+5||$now-$completed>=180||!empty($health['result']['requires_attention']))throw new RuntimeException('HEALTH_STALE');
 AIVisiory\Infrastructure\Db::connect()->query('SELECT 1')->fetchColumn();
 echo "OPERATIONS_READY\n";exit(0);
}catch(Throwable $e){fwrite(STDERR,"OPERATIONS_NOT_READY\n");exit(1);}
