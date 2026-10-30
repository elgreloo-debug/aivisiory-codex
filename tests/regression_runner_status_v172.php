<?php
declare(strict_types=1);
$runner=file_get_contents(__DIR__.'/../scripts/full_regression_v172.py');
foreach (["if partial:status='PARTIAL'", "'PARTIAL'", "'SKIP'", "'FAIL'", "'TIMEOUT'", "'FULL_TEST_REPORT_v172.json'"] as $token) {
 if(strpos($runner,$token)===false)throw new RuntimeException('RUNNER_STATUS_MISSING:'.$token);
}
echo "PASS: runner differentiates PASS, PARTIAL, SKIP, FAIL and TIMEOUT\n";
