<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorReportAssembler.php';
require_once __DIR__.'/../src/Seo/FactorCoverageSummary.php';
use AIVisiory\Seo\FactorReportAssembler;
use AIVisiory\Seo\FactorCoverageSummary;
function ensure324(bool $value,string $message):void {if(!$value)throw new RuntimeException($message);}
$report=FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>[
 'B01'=>['factor_id'=>'B01','status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>['title_count'=>0]],
 'B02'=>['factor_id'=>'B02','status'=>'OBSERVED','source'=>'HTML_ONLY','evidence'=>['description_count'=>1]],
]]);
$s=FactorCoverageSummary::build($report);
ensure324($s['canonical_total']===349,'total');
ensure324($s['measured_total']===2 && $s['unmeasured_total']===347,'counts');
ensure324($s['review_count']===1 && $s['review_items'][0]['factor_id']==='B01','review');
ensure324($s['by_source']['HTML_ONLY']===2,'source');
ensure324($s['certified_count']===0,'not certified');
$bad=$report;$bad['factors']['B02']['source']='FAKE_PROVIDER';
try {FactorCoverageSummary::build($bad);throw new RuntimeException('source was accepted');}catch(InvalidArgumentException $e){ensure324($e->getMessage()==='INVALID_MEASURED_SOURCE','source rejection');}
echo "PASS factor coverage summary v324\n";
