<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ActionReportFreshness.php';
use AIVisiory\Seo\ActionReportFreshness;
ActionReportFreshness::requireLatest(7,7);
try {ActionReportFreshness::requireLatest(7,8);throw new RuntimeException('Expected stale report rejection');}
catch(DomainException $e){if($e->getMessage()!=='STALE_REPORT')throw $e;}
try {ActionReportFreshness::requireLatest(0,8);throw new RuntimeException('Expected invalid id rejection');}
catch(InvalidArgumentException $e){}
echo "PASS: stale report updates rejected\n";
