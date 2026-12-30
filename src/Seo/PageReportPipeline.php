<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageAnalyzer.php';
require_once __DIR__.'/PageReportIntegrity.php';
require_once __DIR__.'/PageScore.php';
require_once __DIR__.'/HtmlSignals.php';
require_once __DIR__.'/FactorEvidence.php';
require_once __DIR__.'/FactorReportAssembler.php';
require_once __DIR__.'/FactorCoverageSummary.php';
require_once __DIR__.'/HttpCaptureBinding.php';
require_once __DIR__.'/PageReportPresenter.php';
require_once __DIR__.'/PageReportContract.php';
require_once __DIR__.'/HtmlEvidenceInput.php';
/** One deterministic report for synchronous and queued page checks. */
final class PageReportPipeline {
 public const VERSION='page-report-v518';
 /** Never run HTML factors, score or snapshots against a server error page. */
 public static function fromPageCheck(array $page,string $url):array {
  $status=$page['status']??null;
  if(!is_int($status)||$status<200||$status>599||($status>=300&&$status<400))throw new \InvalidArgumentException('INVALID_HTTP_STATUS');
  $capture=$page['http_capture']??null;
  if(!is_array($capture))throw new \InvalidArgumentException('HTTP_CAPTURE_REQUIRED');
  if($status<300)return self::analyze($page['html'],$url,$status,$capture);
  HttpCaptureBinding::assertMatches($capture,$url,$status);
  $observed=HttpFactorEvidence::fromCapture($capture);
  $catalog=CanonicalFactorCatalog::report(CanonicalFactorCatalog::load(dirname(__DIR__,2).'/config/factors.json'),
   ['factors'=>['A01'=>$observed['factors']['A01']]]);
  $catalog['sources']=['HTTP_CAPTURE'];
  $catalog['measured_count']=1;
  $report=['source'=>'HTTP_STATUS_ONLY','url'=>$url,'checked_at'=>gmdate('c'),'http_status'=>$status,
   'analysis_version'=>'page-http-failure-v1','score'=>null,'score_status'=>'NOT_CALCULATED',
   'issues'=>1,'passed'=>0,'checks_total'=>1,'checks'=>[['id'=>'http_status','status'=>'ISSUE',
    'evidence'=>'HTTP '.$status,'evidence_type'=>'FACT','recommendation'=>'Verify the intended HTTP response and repeat the check.']],
   'data_provenance'=>['page_html'=>'NOT_ANALYZED','http_observed_at'=>$capture['observed_at']??null,
    'link_checks'=>'NOT_PERFORMED','google_index'=>'NOT_VERIFIED'],
   'canonical_factor_report'=>$catalog,'factor_coverage_summary'=>FactorCoverageSummary::build($catalog)];
  $report['actionable_summary']=PageReportPresenter::build($report);
  PageReportIntegrity::validate($report);
  PageReportContract::assertConsistent($report);
  return $report;
 }
 /** Explicit runtime readiness for real HTML parsing; fixtures are not a substitute. */
 public static function runtimeRequirements():array {
  $extensions=['dom'=>class_exists('DOMDocument'),'mbstring'=>function_exists('mb_strlen'),'libxml'=>function_exists('libxml_use_internal_errors')];
  return ['ready'=>!in_array(false,$extensions,true),'requirements'=>$extensions,
   'mode'=>'REAL_HTML_PARSING','external_api_required'=>false,'database_required'=>false];
 }
 public static function analyze(string $html,string $url,int $httpStatus=200,?array $httpCapture=null,?string $verifiedBrand=null):array {
  $readiness=self::runtimeRequirements();
  if(!$readiness['ready'])throw new \RuntimeException('PAGE_REPORT_RUNTIME_MISSING_'.implode('_',array_keys(array_filter($readiness['requirements'],static fn(bool $ready):bool=>!$ready))));
  HtmlEvidenceInput::validate($html,$url);
  $report=PageAnalyzer::analyze($html,$url,$httpStatus);
  $score=PageScore::calculate($report);
  $effectiveUrl=null;
  if($httpCapture!==null){HttpCaptureBinding::assertMatches($httpCapture,$report['url'],$httpStatus);$effectiveUrl=$httpCapture['responses'][count($httpCapture['responses'])-1]['url'];}
  $signals=HtmlSignals::inspect($html,$url,$verifiedBrand,$effectiveUrl,inspectModificationDates:true,allowUnavailableDates:true);
  if($signals['url']!==$report['url'])throw new \LogicException('URL_MISMATCH');
  if($signals['robots_meta']!==$report['robots_meta']||$signals['noindex_meta_detected']!==$report['noindex_meta_detected']||$signals['nofollow_meta_detected']!==$report['nofollow_meta_detected'])throw new \LogicException('ROBOTS_POLICY_MISMATCH');
  $htmlEvidence=FactorEvidence::fromSignals($signals);
  $combined=array_merge($report,$score,[
   'html_signals'=>$signals,
   'factor_evidence'=>$htmlEvidence,
   'canonical_factor_report'=>FactorReportAssembler::build($htmlEvidence,$httpCapture),
   'analysis_version'=>self::VERSION,
   'data_provenance'=>['page_html'=>$httpCapture===null?'SUPPLIED_HTML':'CAPTURE_BOUND_HTML','link_checks'=>'NOT_PERFORMED','google_index'=>'NOT_VERIFIED'],
  ]);
  if($httpCapture!==null&&array_key_exists('observed_at',$httpCapture)){
   $combined['data_provenance']['http_observed_at']=$httpCapture['observed_at'];
   PageReportIntegrity::validateCaptureTime($combined);
  }
  $combined['factor_coverage_summary']=FactorCoverageSummary::build($combined['canonical_factor_report']);
  $combined['actionable_summary']=PageReportPresenter::build($combined);
  PageReportContract::assertConsistent($combined);
  return $combined;
 }
}
