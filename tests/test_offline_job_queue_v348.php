<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobQueue.php';
use AIVisiory\Services\OfflineJobQueue as Q;
function expectFail(callable $f):void {try{$f();}catch(\Throwable $e){return;}throw new \RuntimeException('Expected rejection');}
$input=['url'=>'https://example.com','keywords'=>['a','b'],'threshold'=>10];
if(Q::decodeInput(Q::encodeInput($input))!==$input)throw new \RuntimeException('Roundtrip failed');
expectFail(fn()=>Q::encodeInput(['api_key'=>'x']));
expectFail(fn()=>Q::encodeInput(['nested'=>['refreshToken'=>'x']]));
expectFail(fn()=>Q::encodeInput(['v'=>INF]));
expectFail(fn()=>Q::encodeInput(['v'=>str_repeat('x',Q::MAX_INPUT_BYTES+1)]));
expectFail(fn()=>Q::decodeInput('{bad'));
expectFail(fn()=>Q::decodeInput('"not an object"'));
expectFail(fn()=>Q::encodeInput(['x'=>new stdClass()]));
echo "PASS offline job queue input contract v348\n";
