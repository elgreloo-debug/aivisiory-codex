<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
function rejects(callable $fn):void {try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Expected duplicate URL rejection');}
$target='https://Example.ORG:443/page/#section';
rejects(fn()=>$gateway->evaluateContentGaps($target,[],[['url'=>'https://example.org/page','keywords'=>['x']]]));
rejects(fn()=>$gateway->evaluateContentGaps('https://target.org/',[],[
 ['url'=>'https://Competitor.org:443/a#one','keywords'=>['x']],
 ['url'=>'https://competitor.org/a/','keywords'=>['y']]
]));
rejects(fn()=>$gateway->evaluateCannibalization([
 ['url'=>'http://EXAMPLE.org:80/a#one','keywords'=>['x']],
 ['url'=>'http://example.org/a/','keywords'=>['x']]
]));
$ok=$gateway->evaluateCannibalization([
 ['url'=>'https://example.org/a?variant=1','keywords'=>['x']],
 ['url'=>'https://example.org/a?variant=2','keywords'=>['x']]
]);
if($ok['result']['overlap_count']!==1)throw new RuntimeException('Distinct query URLs must remain distinct');
echo "PASS URL identity normalization v416\n";
