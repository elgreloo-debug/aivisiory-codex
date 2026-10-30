<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobBatchWorker.php';
use AIVisiory\Services\OfflineJobBatchWorker;
foreach([0,-1,51,999] as $bad){try{OfflineJobBatchWorker::validateLimit($bad);throw new RuntimeException('accepted invalid limit');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_WORKER_LIMIT')throw $e;}}
foreach([1,10,50] as $ok)OfflineJobBatchWorker::validateLimit($ok);
$ref=new ReflectionMethod(OfflineJobBatchWorker::class,'drain');
if(!$ref->isPublic()||$ref->getNumberOfRequiredParameters()!==4)throw new RuntimeException('missing worker contract');
$source=file_get_contents(__DIR__.'/../src/Services/OfflineJobBatchWorker.php');
foreach(['status=?','VALIDATED','JobSupervisor::run','NEEDS_RECONCILIATION','billable'] as $needle)if(!str_contains($source,$needle))throw new RuntimeException('missing safety boundary '.$needle);
echo "PASS offline batch worker v351\n";
