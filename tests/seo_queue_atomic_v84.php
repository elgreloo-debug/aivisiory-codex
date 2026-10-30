<?php
require_once __DIR__.'/../src/Seo/PageCheckLimiter.php';
require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Seo\SeoJobQueue;
use AIVisiory\Seo\PageCheckLimiter;
$queue=file_get_contents(__DIR__.'/../src/Seo/SeoJobQueue.php');
$single=file_get_contents(__DIR__.'/../public/page_check_enqueue.php');
$batch=file_get_contents(__DIR__.'/../public/seo_batch_enqueue.php');
$limiter=file_get_contents(__DIR__.'/../src/Seo/PageCheckLimiter.php');
foreach([$single,$batch] as $endpoint){if(!str_contains($endpoint,'SeoJobQueue::enqueueLimited(')||str_contains($endpoint,'SeoJobQueue::activeJob('))throw new RuntimeException('Nonatomic endpoint');}
foreach(['FOR UPDATE','PageCheckLimiter::reserve($db,$tenant,$user,$url)','if($db->inTransaction())$db->rollBack()','INTERVAL 180 SECOND'] as $token){if(!str_contains($queue,$token))throw new RuntimeException('Missing queue contract: '.$token);}
if(!str_contains($limiter,'$ownTransaction=!$db->inTransaction()'))throw new RuntimeException('Limiter transaction composition missing');
if(!method_exists(SeoJobQueue::class,'enqueueLimited'))throw new RuntimeException('Method missing');
echo "seo_queue_atomic_v84 static contract OK\n";
