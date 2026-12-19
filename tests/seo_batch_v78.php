<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Seo\SeoJobQueue;
$r=new ReflectionClass(SeoJobQueue::class);
foreach(['acquireWorkerSlot','releaseWorkerSlot','summary','enqueue','claim','assertLease'] as $m){if(!$r->hasMethod($m))throw new RuntimeException('Missing '.$m);}
$batch=file_get_contents(__DIR__.'/../public/seo_batch_enqueue.php');
foreach(['requireCsrf','ProjectRepository::activeProject','urlAccess','SeoJobQueue::enqueueLimited'] as $needle){if(!str_contains($batch,$needle))throw new RuntimeException('Missing '.$needle);}
$worker=file_get_contents(__DIR__.'/../scripts/seo_worker.php');if(!str_contains($worker,'acquireWorkerSlot'))throw new RuntimeException('Missing worker cap');
echo "seo_batch_v78 OK (static contracts; MySQL not tested)\n";
