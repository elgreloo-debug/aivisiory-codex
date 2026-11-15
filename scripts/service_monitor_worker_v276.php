<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Services/ChildConnectionGuard.php';require_once __DIR__.'/../src/Services/OfflineWorkerLimits.php';require_once __DIR__.'/../src/Services/ProcessDeadline.php';
$boundedChild=$argc===2&&$argv[1]==='--bounded-child';
if($argc!==1&&!$boundedChild){fwrite(STDERR,"INVALID_WORKER_OPTIONS\n");exit(2);}
if(\AIVisiory\ServiceWorkbench\PilotLimits::enabled()&&!$boundedChild){
 $result=\AIVisiory\Services\ProcessDeadline::run(\AIVisiory\Services\OfflineWorkerLimits::command(__FILE__,['--bounded-child']),300,'',\AIVisiory\Services\ChildConnectionGuard::watch());
 echo \AIVisiory\Services\ChildConnectionGuard::output($result['stdout']);if($result['stderr']!=='')fwrite(STDERR,$result['stderr']);
 if(!$result['stop_confirmed']){fwrite(STDERR,"MONITOR_WORKER_STOP_UNCONFIRMED\n");exit(1);}
 // Monitor tick is transactional and emits local alerts only. Do not fake completion on timeout.
 exit(!$result['guard_failed']&&!$result['timed_out']&&$result['exit_code']===0?0:1);
}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/ServiceWorkbench/MonitorWorker.php';
try{$db=\AIVisiory\Infrastructure\Db::connect();if($boundedChild)\AIVisiory\Services\ChildConnectionGuard::announce($db);echo json_encode(\AIVisiory\ServiceWorkbench\MonitorWorker::tick($db),JSON_THROW_ON_ERROR).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,"Monitor worker failed; inspect configuration and database state.\n");exit(1);}
