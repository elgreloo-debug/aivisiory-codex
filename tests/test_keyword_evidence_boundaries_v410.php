<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalContentGapEvaluator.php';
require_once __DIR__.'/../src/Services/LocalCannibalizationEvaluator.php';
use AIVisiory\Services\LocalContentGapEvaluator as Gap;
use AIVisiory\Services\LocalCannibalizationEvaluator as Cann;
function reject(callable $call,string $expected):void {try{$call();throw new RuntimeException('Expected rejection: '.$expected);}catch(InvalidArgumentException $e){if($e->getMessage()!==$expected)throw $e;}}
$bad="broken\xFFutf8";
reject(fn()=>Gap::evaluate('https://example.org/',[$bad],[['url'=>'https://competitor.org/','keywords'=>['valid']]]),'INVALID_KEYWORD');
reject(fn()=>Gap::evaluate('https://example.org/',[],[['url'=>'https://competitor.org/','keywords'=>[$bad]]]),'INVALID_KEYWORD');
reject(fn()=>Cann::evaluate([['url'=>'https://example.org/a','keywords'=>[$bad]],['url'=>'https://example.org/b','keywords'=>['valid']]]),'INVALID_CANNIBALIZATION_KEYWORD');
$g=Gap::evaluate('https://example.org/',['blue widget'],[['url'=>'https://competitor.org/','keywords'=>['red widget','red widget','blue widget']]]);
if($g['result']['gap_count']!==1 || $g['result']['gaps'][0]['competitor_count']!==1)throw new RuntimeException('Duplicate competitor keyword inflated support');
$c=Cann::evaluate([['url'=>'https://example.org/a','keywords'=>['Blue Widget','blue widget']],['url'=>'https://example.org/b','keywords'=>['blue widget']]]);
if($c['result']['overlap_count']!==1 || $c['result']['page_pairs'][0]['shared_keyword_count']!==1)throw new RuntimeException('Duplicate keyword inflated overlap');
echo "PASS: keyword input boundaries and evidence deduplication v410\n";
