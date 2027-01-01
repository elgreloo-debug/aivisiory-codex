<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Impact\ImpactCalculator;
require_once __DIR__.'/../ImpactCalculator.php';
require_once __DIR__.'/PageCheckDiff.php';
/** Unified post-fix outcomes. Technical verification and business metrics remain distinct. */
final class SeoOutcomeReport {
 public static function build(array $beforeReport,array $afterReport,array $metricReports=[]):array {
  $checks=PageCheckDiff::compare($beforeReport,$afterReport);
  $allowed=['gsc'=>['clicks','impressions','ctr','average_position'],'ga4'=>['organic_sessions','key_events','revenue']];
  $out=[];
  foreach($metricReports as $r){
   if(!is_array($r))throw new \InvalidArgumentException('INVALID_METRIC_REPORT');
   $source=strtolower((string)($r['source']??''));$metric=(string)($r['metric']??'');
   if(!in_array($metric,$allowed[$source]??[],true))throw new \InvalidArgumentException('INVALID_METRIC');
   $comparison=$r['comparison']??null;
   if(!is_array($comparison)||!in_array($comparison['status']??null,['OBSERVED_CHANGE','INSUFFICIENT_DATA','NOT_COMPARABLE'],true))throw new \InvalidArgumentException('INVALID_COMPARISON');
   $item=['source'=>strtoupper($source),'metric'=>$metric,'status'=>$comparison['status'],'before_period'=>$r['before_period']??null,'after_period'=>$r['after_period']??null];
   if($metric==='revenue'&&is_string($r['currency']??null)&&preg_match('/^[A-Z]{3}$/D',$r['currency']))$item['currency']=$r['currency'];
   if($comparison['status']==='OBSERVED_CHANGE'){
    $change=ImpactCalculator::change($comparison['before']??null,$comparison['after']??null,$metric);
    foreach(['before','after','delta','relative_pct','direction','percentage_points'] as $field)$item[$field]=$change[$field];
   }else{$item['reason']=$comparison['reason']??'Insufficient comparable verified data';}
   $out[]=$item;
  }
  return ['technical'=>['fixed'=>$checks['summary']['fixed'],'new_issues'=>$checks['summary']['new_issues'],'remaining'=>$checks['summary']['remaining'],'details'=>$checks],
   'business_metrics'=>$out,'metric_status'=>$out?'REPORTED':'NO_CONNECTED_METRICS',
   'attribution'=>'Observed metric changes are not proof that SEO fixes caused them. Compare equal complete periods and matched URL/device/country/search type; allow for indexing and reporting delays.',
   'source_policy'=>'Technical fixes verified by fresh HTML checks; traffic and positions only from authorized GSC/GA4 or explicitly verified provider data.'];
 }
}
