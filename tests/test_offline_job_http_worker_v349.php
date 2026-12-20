<?php
declare(strict_types=1);
$api=file_get_contents(__DIR__.'/../public/api/offline-jobs.php');
$worker=file_get_contents(__DIR__.'/../scripts/run_offline_job.php');
$queue=file_get_contents(__DIR__.'/../src/Services/OfflineJobQueue.php');
$gate=file_get_contents(__DIR__.'/../src/Services/ProjectQueueLimits.php');
foreach(['Security::requireIdentity','ProjectRepository::activeProject','Security::requireCsrf',"['create','enqueue']",'OfflineJobQueue::enqueue'] as $needle){if(!str_contains($api,$needle))throw new RuntimeException('API_MISSING_'.$needle);}
foreach(["PHP_SAPI!=='cli'",'OfflineJobRunner::runQueued','Db::connect','OFFLINE_JOB_FAILED'] as $needle){if(!str_contains($worker,$needle))throw new RuntimeException('WORKER_MISSING_'.$needle);}
if(!str_contains($queue,'FOR UPDATE')||(!str_contains($queue,'ProjectQueueLimits::begin(')||!str_contains($gate,'beginTransaction')))throw new RuntimeException('QUEUE_TRANSACTION_MISSING');
$cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../scripts/run_offline_job.php').' 2>&1';
exec($cmd,$output,$exit);
if($exit!==2 || !str_contains(implode(' ',$output),'Usage:'))throw new RuntimeException('WORKER_BAD_ARGS_NOT_REJECTED');
echo "PASS: API route contract, worker CLI guard, queue transaction contract, invalid worker arguments\n";
