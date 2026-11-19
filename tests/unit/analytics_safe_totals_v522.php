<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Analytics.php';
use AIVisiory\ServiceWorkbench\Analytics;
$method = new ReflectionMethod(Analytics::class, 'sum');
$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException($label);
    $checks++;
};
$max = 9007199254740991;
$assert($method->invoke(null, 0, 0) === 0, 'zero total');
$assert($method->invoke(null, $max - 1, 1) === $max, 'maximum safe total');
foreach ([[$max, 1], [1, $max], [-1, 0], [0, -1]] as [$a, $b]) {
    try {
        $method->invoke(null, $a, $b);
        throw new RuntimeException('unsafe sum accepted');
    } catch (InvalidArgumentException $e) {
        $assert($e->getMessage() === 'METRIC_TOTAL_TOO_LARGE', 'unsafe sum rejected');
    }
}
echo 'PASS '.$checks." safe total assertions\n";
