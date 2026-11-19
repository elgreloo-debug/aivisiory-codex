<?php
declare(strict_types=1);
/**
 * Independent, bounded P05/decline_detection numeric and input oracles.
 * Run: php tests/decline_numeric_oracles.php
 * This executes the actual LocalDataProcessors class, without APIs or billing.
 * Passing does not imply full P05, source, UI, finance or production acceptance.
 */
require_once __DIR__.'/../src/Services/LocalDataProcessors.php';

use AIVisiory\Services\LocalDataProcessors;

$cases = [
 ['100_to_80_inclusive', [100, 80], 1],
 ['100_to_81_excluded', [100, 81], 0],
 ['100_to_79_included', [100, 79], 1],
 ['zero_to_zero', [0, 0], 0],
 ['zero_to_positive', [0, 100], 0],
 ['equal_values', [100, 100], 0],
 ['increase', [100, 120], 0],
 ['gradual_39_percent_total', [100, 85, 72, 61], 0],
 ['two_adjacent_alerts', [100, 80, 64], 2],
 ['decimal_exact_boundary', [1.25, 1.0], 1],
 ['decimal_above_boundary', [1.25, 1.00001], 0],
 ['small_exact_boundary', [0.000005, 0.000004], 1],
 ['large_safe_integer_boundary', [9007199254740990, 7205759403792792], 1],
];
$failures = [];
foreach ($cases as [$name, $values, $expected]) {
    $history = [];
    foreach ($values as $i => $value) {
        $history[] = ['date' => gmdate('Y-m-d', strtotime('2026-01-01 UTC') + 86400 * $i), 'value' => $value];
    }
    try {
        $result = LocalDataProcessors::run('decline_detection', ['history' => $history]);
        $actual = count($result['result']['alerts'] ?? []);
        if ($actual !== $expected) $failures[] = "$name: expected $expected, got $actual";
    } catch (Throwable $e) {
        $failures[] = "$name: unexpected ".get_class($e).' '.$e->getMessage();
    }
}
$invalid = [
 ['string_metric', [['date'=>'2026-01-01','value'=>'100'],['date'=>'2026-01-02','value'=>80]]],
 ['boolean_metric', [['date'=>'2026-01-01','value'=>true],['date'=>'2026-01-02','value'=>80]]],
 ['negative_metric', [['date'=>'2026-01-01','value'=>-1],['date'=>'2026-01-02','value'=>0]]],
 ['duplicate_date', [['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-01','value'=>80]]],
 ['reversed_date', [['date'=>'2026-01-02','value'=>100],['date'=>'2026-01-01','value'=>80]]],
 ['invalid_calendar_date', [['date'=>'2026-02-30','value'=>100],['date'=>'2026-03-01','value'=>80]]],
 ['unsafe_integer', [['date'=>'2026-01-01','value'=>9007199254740992],['date'=>'2026-01-02','value'=>80]]],
];
foreach ($invalid as [$name, $history]) {
    try {
        LocalDataProcessors::run('decline_detection', ['history'=>$history]);
        $failures[] = "$name: expected rejection, input accepted";
    } catch (InvalidArgumentException $expected) {
        // Correctly rejected by actual processor.
    } catch (Throwable $e) {
        $failures[] = "$name: unexpected ".get_class($e).' '.$e->getMessage();
    }
}
$total = count($cases) + count($invalid);
foreach ($failures as $failure) fwrite(STDERR, "FAIL $failure\n");
echo 'decline_numeric_oracles: '.($total-count($failures))."/$total PASS\n";
exit($failures ? 1 : 0);
