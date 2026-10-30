<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Seo\SeoJobQueue;
function ok(bool $v,string $m):void {if(!$v)throw new RuntimeException($m);}
ok(SeoJobQueue::isTemporary(new RuntimeException('HTTP_STATUS_503')),'503 retry');
ok(SeoJobQueue::isTemporary(new RuntimeException('FETCH_FAILED')),'fetch retry');
ok(!SeoJobQueue::isTemporary(new RuntimeException('HTTP_STATUS_404')),'404 permanent');
ok(!SeoJobQueue::isTemporary(new RuntimeException('URL_NOT_FOUND')),'missing permanent');
$s=file_get_contents(__DIR__.'/../src/Seo/SeoJobQueue.php');
ok(str_contains($s,'FROM project_urls WHERE id=:u') && str_contains($s,'FOR UPDATE'),'stable lock');
ok(str_contains($s,'LEASE_EXHAUSTED'),'reaper');
$w=file_get_contents(__DIR__.'/../scripts/seo_worker.php');
ok(str_contains($w,'assertLease') && str_contains($w,'beginTransaction'),'fenced commit');
echo "seo_queue_reliability_v77 OK (unit/static; no MySQL concurrency test)\n";
