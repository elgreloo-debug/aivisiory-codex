<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Input.php';
require_once __DIR__.'/../src/ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\Analyses;
$data=['start'=>'2026-10-01','end'=>'2026-10-20','pages'=>[
 ['url'=>'https://example.com/','keywords'=>['oil filter']],
 ['url'=>'https://a.example.com/','keywords'=>['oil filter','brake pads','spark plugs']],
 ['url'=>'https://b.example.com/','keywords'=>['brake pads']]
]];
$result=Analyses::run('content_gaps',$data,['url'=>'https://example.com/']);
assert(count($result['gap_evidence'])===2);
assert($result['gap_evidence'][0]['keyword']==='brake pads');
assert($result['gap_evidence'][0]['competitor_pages']===2);
assert($result['gap_evidence'][0]['competitor_coverage_percent']===100.0);
assert($result['metrics']['missing_terms']===2);
echo "PASS content_gap_evidence_v292\n";
