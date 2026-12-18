<?php
declare(strict_types=1);
use AIVisiory\DataLifecycle\ReviewPolicy as Review;
require_once __DIR__.'/../src/DataLifecycle/ReviewPolicy.php';

$age = 180 * 86400;
foreach (['source_files','reports','logs','financial_records'] as $key) {
    foreach ([-1,0,1] as $delta) {
        $expected = $key === 'financial_records' ? 'PROTECTED' : ($delta < 0 ? 'KEEP' : 'REVIEW_REQUIRED');
        if (Review::review($key,1,$age+1+$delta,false,false) !== $expected ||
            Review::review($key,1,$age+1+$delta,true,false) !== 'HOLD' ||
            Review::review($key,1,$age+1+$delta,false,true) !== 'PROTECTED') throw new RuntimeException($key);
    }
}
foreach ([[86400,14400,true,true],[86401,14400.01,false,false],[null,1,null,true]] as [$age,$elapsed,$rpo,$rto]) {
    $result = Review::recovery($age,$elapsed);
    if ($result['within_rpo'] !== $rpo || $result['within_rto'] !== $rto) throw new RuntimeException('objectives');
}
echo "PASS retention and recovery boundaries\n";
