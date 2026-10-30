<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Seo\SeoJobQueue;
$methods=['enqueue','status','claim','finish','retryOrFail'];foreach($methods as $method){if(!method_exists(SeoJobQueue::class,$method))throw new RuntimeException($method);}
$schema=file_get_contents(__DIR__.'/../sql/013_seo_jobs.sql');if(!str_contains($schema,'idx_seo_jobs_claim'))throw new RuntimeException('schema');
$worker=file_get_contents(__DIR__.'/../scripts/seo_worker.php');if(!str_contains($worker,"PHP_SAPI!=='cli'"))throw new RuntimeException('CLI only');
echo "SEO queue contract OK\n";
