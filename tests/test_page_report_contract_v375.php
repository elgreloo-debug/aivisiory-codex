<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/CanonicalFactorCatalog.php';
require_once dirname(__DIR__).'/src/Seo/FactorCoverageSummary.php';
require_once dirname(__DIR__).'/src/Seo/PageReportPresenter.php';
require_once dirname(__DIR__).'/src/Seo/PageReportContract.php';
use AIVisiory\Seo\{CanonicalFactorCatalog,FactorCoverageSummary,PageReportPresenter,PageReportContract};
function verify(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejects(array $report,string $message):void{try{PageReportContract::assertConsistent($report);}catch(DomainException|InvalidArgumentException $e){return;}throw new RuntimeException($message);}
$registry=CanonicalFactorCatalog::load(dirname(__DIR__).'/config/factors.json');
$factor=CanonicalFactorCatalog::report($registry,['factors'=>[]]);
$report=['source'=>'LIVE_HTML','checks'=>[],'canonical_factor_report'=>$factor,'factor_coverage_summary'=>FactorCoverageSummary::build($factor)];
$report['actionable_summary']=PageReportPresenter::build($report);
PageReportContract::assertConsistent($report);
verify($report['factor_coverage_summary']['unmeasured_total']===349,'unmeasured count');
$bad=$report;$bad['factor_coverage_summary']['measured_total']=1;rejects($bad,'coverage drift accepted');
$bad=$report;$bad['actionable_summary']['action_plan'][]=['step'=>1];rejects($bad,'orphan action accepted');
$bad=$report;$bad['actionable_summary']['findings'][]=['id'=>'factor_G15','priority'=>'medium','recommendation'=>'invalid'];$bad['actionable_summary']['action_plan'][]=['step'=>1,'finding_id'=>'factor_G15','priority'=>'medium'];$bad['actionable_summary']['priorities']['medium']=1;$bad['actionable_summary']['completion']['total']=1;$bad['actionable_summary']['completion']['remaining']=1;$bad['actionable_summary']['next_action']='invalid';rejects($bad,'unmeasured factor became actionable');
echo "PASS page report consistency v375\n";
