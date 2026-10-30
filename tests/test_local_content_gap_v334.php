<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
$result=$gateway->evaluateContentGaps('https://example.org/a',['oil filter','brakes'],[
 ['url'=>'https://competitor.org/','keywords'=>['brakes','timing belt','spark plugs']],
 ['url'=>'https://competitor2.org/','keywords'=>['timing belt','spark plugs','brakes']]
]);
assert($result['result']['gap_count']===2);
assert($result['result']['gaps'][0]['competitor_count']===2);
assert($result['source']==='USER_SUPPLIED_DATA');
$cases=[
 ['https://example.org/a',[],[['url'=>'https://example.org/a','keywords'=>['x']]]],
 ['https://example.org/a',[],[['url'=>'https://user:pass@evil.org','keywords'=>['x']]]],
 ['https://example.org/a',[],[['url'=>'https://competitor.org','keywords'=>[42]]]],
];
foreach($cases as $case){$rejected=false;try{$gateway->evaluateContentGaps(...$case);}catch(InvalidArgumentException $e){$rejected=true;}if(!$rejected)throw new RuntimeException('EXPECTED_REJECTION');}
echo "PASS content gap evaluator v334\n";
