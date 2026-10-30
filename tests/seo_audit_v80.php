<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$l=file_get_contents($root.'/src/Seo/PageCheckLimiter.php');
$q=file_get_contents($root.'/src/Seo/SeoJobQueue.php');
$f=file_get_contents($root.'/src/Seo/SafePageFetcher.php');
foreach(['beginTransaction()','commit()','rollBack()'] as $needle)if(!str_contains($l,$needle))throw new RuntimeException('Missing limiter transaction');
foreach(['activeJob(','JOB_LEASE_LOST','locked_until>UTC_TIMESTAMP()'] as $needle)if(!str_contains($q,$needle))throw new RuntimeException('Missing queue guard');
if(str_contains($f,'$headers.='))throw new RuntimeException('Unbounded header collection');
echo "seo_audit_v80 OK (static contract)\n";
