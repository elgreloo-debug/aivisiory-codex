<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/StoredFactorCoverage.php';
use AIVisiory\Seo\StoredFactorCoverage;
$categories=[];
foreach(range('A','P') as $i=>$letter){$n=$i===0?34:21;$categories[$letter]=['total'=>$n,'OBSERVED'=>$i===0?1:0,'NEEDS_REVIEW'=>$i===0?1:0,'NOT_MEASURED'=>$n-($i===0?2:0)];}
$report=['factor_coverage_summary'=>['canonical_total'=>349,'measured_total'=>2,'unmeasured_total'=>347,'status_counts'=>['OBSERVED'=>1,'NEEDS_REVIEW'=>1,'NOT_MEASURED'=>347],'by_category'=>$categories,'by_source'=>['HTML_ONLY'=>2],'review_count'=>1,'review_items'=>[['factor_id'=>'A01']]]];
assert(StoredFactorCoverage::read($report)['measured']===2);
assert(StoredFactorCoverage::read([])===null);
$bad=$report;$bad['factor_coverage_summary']['measured_total']=349;
assert(StoredFactorCoverage::read($bad)===null);
$bad=$report;$bad['factor_coverage_summary']['by_category']['A']['total']=348;
assert(StoredFactorCoverage::read($bad)===null);
echo "PASS stored factor coverage v325\n";
