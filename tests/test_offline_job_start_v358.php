<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/OfflineJobStart.php';
require_once __DIR__.'/../src/Services/OfflineJobRunner.php';
use AIVisiory\Finance\JobBillingPolicy;
use AIVisiory\Services\OfflineJobQueue;
function ensure(bool $condition,string $name):void {if(!$condition)throw new RuntimeException($name);}
ensure(strlen(JobBillingPolicy::bindingKey(1,2,'job-1'))>20,'binding key');
ensure(OfflineJobQueue::decodeInput(OfflineJobQueue::encodeInput(['url'=>'https://example.com']))['url']==='https://example.com','input roundtrip');
$start=file_get_contents(__DIR__.'/../src/Finance/OfflineJobStart.php');
$gate=file_get_contents(__DIR__.'/../src/Services/ProjectQueueLimits.php');
$runner=file_get_contents(__DIR__.'/../src/Services/OfflineJobRunner.php');
ensure(str_contains($start,'ProjectQueueLimits::begin(')&&str_contains($gate,'beginTransaction()')&&str_contains($start,'rollBack()')&&str_contains($start,'commit()'),'transaction boundaries');
ensure(str_contains($start,"SET state='RUNNING'")&&str_contains($start,'SET status=?,revision=?,snapshot_json=?'),'atomic state changes');
ensure(str_contains($start,'FOR UPDATE')&&str_contains($start,'reserved_cents'),'reservation locking');
ensure(str_contains($runner,'OfflineJobStart::claim')&&str_contains($runner,'OfflineJobQueue::claim'),'both execution paths');
echo "PASS v358 atomic-start contract (static; MySQL integration pending)\n";
