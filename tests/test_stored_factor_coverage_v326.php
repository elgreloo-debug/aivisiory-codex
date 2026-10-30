<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/StoredFactorCoverage.php';
use AIVisiory\Seo\StoredFactorCoverage;
$categories=[];
foreach(range('A','P') as $i=>$letter){
 $n=$i===0?34:21;
 $categories[$letter]=['total'=>$n,'OBSERVED'=>$i===0?1:0,'NEEDS_REVIEW'=>$i===0?1:0,'NOT_MEASURED'=>$n-($i===0?2:0)];
}
$summary=['canonical_total'=>349,'measured_total'=>2,'unmeasured_total'=>347,
 'status_counts'=>['OBSERVED'=>1,'NEEDS_REVIEW'=>1,'NOT_MEASURED'=>347],
 'by_category'=>$categories,'by_source'=>['HTML_ONLY'=>2],
 'review_count'=>1,'review_items'=>[['factor_id'=>'A01']]];
// 34 + 15*21 = 349.
$read=static fn(array $s)=>StoredFactorCoverage::read(['factor_coverage_summary'=>$s]);
if(($read($summary)['measured']??null)!==2)throw new RuntimeException('VALID_SUMMARY_REJECTED');
$mutations=[
 static function (&$s){$s['by_category']['A']['OBSERVED']=0;},
 static function (&$s){unset($s['by_category']['P']);},
 static function (&$s){$s['by_source']['HTML_ONLY']=1;},
 static function (&$s){$s['by_source']['FORGED']=1;},
 static function (&$s){$s['review_count']=0;},
 static function (&$s){$s['review_items']=[];},
 static function (&$s){$s['by_category']['B']['NEEDS_REVIEW']=1;},
];
foreach($mutations as $i=>$mutate){$bad=$summary;$mutate($bad);if($read($bad)!==null)throw new RuntimeException('MUTATION_ACCEPTED_'.$i);}
echo "PASS stored factor coverage v326\n";
