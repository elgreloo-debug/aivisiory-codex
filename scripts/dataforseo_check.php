<?php
declare(strict_types=1);
use AIVisiory\Platform\DataForSeoConnection as Connection;

if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/../src/Platform/DataForSeoConnection.php';
try {
    foreach (array_slice($argv,1) ?: ['account','languages'] as $op) {
        $rows = Connection::fetch($op);
        $count = match ($op) {
            'account' => (int)$rows['connected'],
            'languages' => count(array_column($rows,'language_code')),
            'locations-us' => count(array_column($rows,'location_code')),
            'sandbox-serp' => count(array_filter($rows[0]['items']??[],
                static fn(array $item):bool => ($item['type']??null)==='organic' && !empty($item['url']))),
        };
        if (!$count) throw new RuntimeException('NO_USABLE_DATA');
        echo "PASS $op count=$count cost=0 USD\n";
        unset($rows);
    }
} catch (Throwable $e) {
    $reason = preg_match('/^[A-Z0-9_]{1,40}$/D',$e->getMessage()) ? $e->getMessage() : 'CHECK_FAILED';
    fwrite(STDERR, "FAIL $reason\n");
    exit(1);
}
