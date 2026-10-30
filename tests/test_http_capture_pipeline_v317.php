<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorReportAssembler.php';
use AIVisiory\Seo\FactorReportAssembler;
$capture=['source'=>'HTTP_CAPTURE','responses'=>[['url'=>'https://example.org/','status'=>200,'headers'=>['x-robots-tag'=>['noindex']],'ttfb_ms'=>35.0,'duration_ms'=>81.0]]];
$report=FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>[]],$capture);
if($report['canonical_total']!==349||$report['factors']['A04']['status']!=='NEEDS_REVIEW'||$report['factors']['C04']['evidence']['captured_ttfb_ms']!==35.0||$report['factors']['C22']['status']!=='OBSERVED')throw new RuntimeException('HTTP_CAPTURE_PIPELINE_FAILED');
if($report['counts']['NOT_MEASURED']!==342)throw new RuntimeException('WRONG_FACTOR_COUNT');
echo "PASS HTTP_CAPTURE_PIPELINE_V317\n";
