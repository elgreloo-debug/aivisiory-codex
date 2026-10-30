<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/LocalContentGapEvaluator.php';
require_once dirname(__DIR__).'/src/Services/LocalCannibalizationEvaluator.php';
use AIVisiory\Services\LocalContentGapEvaluator;
use AIVisiory\Services\LocalCannibalizationEvaluator;
$r=LocalContentGapEvaluator::evaluate('https://ours.test/',[],[
 ['url'=>'https://a.test/','keywords'=>['blue widgets','green widgets']],
 ['url'=>'https://b.test/','keywords'=>['blue widgets']]
]);
$d=$r['result']['competitor_support_distribution'];
if($d!==['single_competitor'=>1,'multiple_competitors'=>1,'all_competitors'=>1])throw new RuntimeException('BAD_SUPPORT_DISTRIBUTION');
$r=LocalCannibalizationEvaluator::evaluate([
 ['url'=>'https://ours.test/a','keywords'=>['blue widgets','green widgets']],
 ['url'=>'https://ours.test/b','keywords'=>['blue widgets','green widgets']],
 ['url'=>'https://ours.test/c','keywords'=>['blue widgets']]
]);
$p=$r['result']['page_pairs'];
if(count($p)!==3||$p[0]['shared_keyword_count']!==2||$p[1]['shared_keyword_count']!==1)throw new RuntimeException('BAD_PAIRWISE_OVERLAP');
if($r['billable']!==false)throw new RuntimeException('OFFLINE_RESULT_BILLABLE');
echo "PASS factor-support algorithms v409\n";
