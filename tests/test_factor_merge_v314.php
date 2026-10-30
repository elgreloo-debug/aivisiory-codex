<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\CanonicalFactorCatalog;
$a=['source'=>'HTTP_CAPTURE','factors'=>['A01'=>['factor_id'=>'A01','status'=>'OBSERVED','source'=>'HTTP_CAPTURE']]];
$b=['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B01','status'=>'OBSERVED','source'=>'HTML_ONLY']]];
if(count(CanonicalFactorCatalog::mergeObservations($a,$b)['factors'])!==2)throw new RuntimeException('MERGE_FAILED');
try{CanonicalFactorCatalog::mergeObservations($a,$a);throw new RuntimeException('EXPECTED_COLLISION');}catch(DomainException $e){}
echo "FACTOR_MERGE_V314 PASS\n";
