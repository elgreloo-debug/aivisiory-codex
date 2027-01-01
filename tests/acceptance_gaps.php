<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(77);
require_once __DIR__.'/../scripts/acceptance_gaps.php';

function checkGap(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function rejectGap(callable $attempt): void {
    try { $attempt(); } catch (RuntimeException|InvalidArgumentException $expected) { return; }
    throw new RuntimeException('Accepted invalid historical inventory');
}

$criteria = [
    ['id'=>'service:z:browser_all_locales'],
    ['id'=>'service:a:browser_all_locales'],
    ['id'=>'service:z:repeat_cancel_retry'],
    ['id'=>'factor:M11:source_contract'],
    ['id'=>'factor:M11:specification'],
    ['id'=>'operators:finance']
];
$claim = ['status'=>'PASS','evidence'=>'old.txt'];
$proof = ['evidence'=>['old.txt'=>str_repeat('b',64)]];
$records = [
    'factor/M11'=>['object'=>'factor/M11','gates'=>['specification'=>$claim]] + $proof,
    'service/z'=>['object'=>'service/z','gates'=>['repeat_cancel_retry'=>$claim]] + $proof
];
$gaps = AcceptanceGaps::inventory($criteria, $records);
checkGap($gaps['scope']==='HISTORICAL_GATE_INVENTORY_NOT_ACCEPTANCE', 'Scope');
checkGap($gaps['summary'] === [
    'service'=>['required'=>3,'historical_claims'=>1,'missing'=>2],
    'factor'=>['required'=>2,'historical_claims'=>1,'missing'=>1]
], 'Unexpected counts');
checkGap($gaps['missing_records']===['service/a'], 'Missing object not detected');
checkGap($gaps['missing_by_gate'] === [
    'browser_all_locales'=>['service/a','service/z'],
    'source_contract'=>['factor/M11']
], 'Missing gates by object');
$records['service/a'] = ['object'=>'service/a','gates'=>['browser_all_locales'=>$claim]] + $proof;
$records['service/z']['gates']['browser_all_locales']=$claim;
$records['factor/M11']['gates']['source_contract']=$claim;
$full = AcceptanceGaps::inventory($criteria, $records);
checkGap(!$full['missing_by_gate'] && !$full['missing_records'] && !isset($full['accepted']), 'Inventory grants no acceptance');
rejectGap(fn()=>AcceptanceGaps::inventory([...$criteria,$criteria[0]], $records));
rejectGap(fn()=>AcceptanceGaps::inventory([], $records));
foreach ([
    ['object'=>'factor/M12'],
    ['gates'=>['unknown'=>$claim]],
    ['gates'=>['source_contract'=>['status'=>'FAIL']+$claim]],
    ['gates'=>['source_contract'=>['evidence'=>'missing']+$claim]]
] as $bad) {
    rejectGap(fn()=>AcceptanceGaps::inventory($criteria, ['factor/M11'=>$bad+$records['factor/M11']]+$records));
}
rejectGap(fn()=>AcceptanceGaps::snapshot('HEAD~1'));
echo "PASS historical gaps, absent records, invalid claims and inventory-only scope\n";
