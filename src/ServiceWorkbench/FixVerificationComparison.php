<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Reproduce the baseline producer, never relabel a different producer's metrics with its version. */
final class FixVerificationComparison {
 public const VERSION='fix-verification-20261106';
 public static function build(array $baseline,array $input,int $project,string $lang,array $context):array {
  $producer=$baseline['service']??null;$allowed=['page_seo','technical_seo','metadata','content','geo_readiness','schema','images','internal_links','indexability','robots_sitemap','mobile','broken_links'];
  if(!in_array($producer,$allowed,true))return ['comparison'=>['comparison_version'=>ReportComparison::VERSION,'status'=>'INCOMPARABLE','reason'=>'IDENTITY_MISMATCH','mismatched_fields'=>['service'],'changes'=>[],'not_measured'=>[]],'provenance'=>['baseline_service'=>$producer,'current_method'=>null,'baseline_producer_supported'=>false]];
  $data=array_intersect_key($input,array_flip(['html','url','http_evidence','crawl_evidence','link_responses','brand_reference']));
  if($producer==='page_seo'&&!array_key_exists('brand_reference',$data)&&is_string($baseline['detail']['html_brand_reference']??null))$data['brand_reference']=$baseline['detail']['html_brand_reference'];
  unset($context['report']);$current=Executor::run($producer,$data,$project,$lang,$context);
  return ['comparison'=>ReportComparison::compare($baseline,$current),'provenance'=>['baseline_service'=>$producer,'baseline_method'=>$baseline['version']??null,'current_method'=>$current['version'],'baseline_producer_supported'=>true,'only_current_input_captures_used'=>true]];
 }
}
