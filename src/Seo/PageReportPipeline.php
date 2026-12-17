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
  $signals=HtmlSignals::inspect($html,$url,$verifiedBrand,$effectiveUrl);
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
