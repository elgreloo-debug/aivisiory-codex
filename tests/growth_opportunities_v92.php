<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Growth/OpportunityEngine.php';
use AIVisiory\Growth\OpportunityEngine;
$rows = [
 ['url'=>'https://example.com/a','impressions'=>1000,'clicks'=>10,'position'=>7.2],
 ['url'=>'https://example.com/b','impressions'=>500,'clicks'=>20,'position'=>24.0],
 ['url'=>'https://example.com/c','impressions'=>500,'clicks'=>300,'position'=>2.0],
 ['url'=>'javascript:alert(1)','impressions'=>500,'clicks'=>1,'position'=>7.0],
 ['url'=>'https://example.com/invalid','impressions'=>200,'clicks'=>400,'position'=>7.0],
];
$r=OpportunityEngine::fromGscPages($rows);
assert(count($r)===2);
if(count($r)!==2 || $r[0]['type']!=='CTR_REVIEW' || $r[1]['type']!=='NEAR_PAGE_ONE' || $r[0]['estimated_revenue_gain']!==null) throw new RuntimeException('Growth engine regression');
try {OpportunityEngine::fromGscPages([],1,101);throw new RuntimeException('Expected invalid limit');} catch (InvalidArgumentException $e) {}
echo "Growth opportunity tests passed\n";
