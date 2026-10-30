<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorReportAssembler.php';
require_once __DIR__.'/../src/Seo/FactorCoverageSummary.php';
use AIVisiory\Seo\FactorReportAssembler;
use AIVisiory\Seo\FactorCoverageSummary;
$cases=0;
function expectReject(callable $fn):void {global $cases;try{$fn();throw new RuntimeException('UNEXPECTED_ACCEPTANCE');}catch(InvalidArgumentException|DomainException $e){$cases++;}}
$valid=['source'=>'HTML_ONLY','factors'=>[]];
$r=FactorReportAssembler::build($valid);if(($r['counts']['NOT_MEASURED']??null)!==349)throw new RuntimeException('EMPTY_EVIDENCE_NOT_CONSERVATIVE');$cases++;
$c=FactorCoverageSummary::build($r);if($c['measured_total']!==0||$c['certified_count']!==0)throw new RuntimeException('FALSE_CERTIFICATION');$cases++;
expectReject(fn()=>FactorReportAssembler::build(['source'=>'HTTP_CAPTURE','factors'=>[]]));
expectReject(fn()=>FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['B01'=>['source'=>'HTML_ONLY']]]));
expectReject(fn()=>FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B02','source'=>'HTML_ONLY']]]));
expectReject(fn()=>FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B01','source'=>'HTTP_CAPTURE']]]));
expectReject(fn()=>FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['not-a-factor'=>['factor_id'=>'not-a-factor','source'=>'HTML_ONLY']]]));
expectReject(fn()=>FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B01','source'=>'HTML_ONLY','status'=>'OBSERVED','evidence'=>[]]],],['captured'=>false]));
echo "PASS factor-report provenance adversarial cases=$cases\n";
