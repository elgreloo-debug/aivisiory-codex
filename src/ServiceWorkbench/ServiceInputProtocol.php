<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/HtmlServiceInput.php';require_once __DIR__.'/NativeImport.php';require_once __DIR__.'/ServiceBranchContracts.php';
/** Common validation precedes source normalization and branch discrimination. Algorithms unchanged. */
final class ServiceInputProtocol {
 public const VERSION='service-input-protocol-20261106-p1';
 public const HTML_SERVICES=['page_seo','technical_seo','metadata','content','geo_readiness','schema','images','internal_links','indexability','robots_sitemap','fix_verification','broken_links','mobile','search_intent','keyword_recommendations'];
 private static function basic(array $data):void {
  if($data!==[]&&array_is_list($data))throw new \InvalidArgumentException('INVALID_SERVICE_INPUT');Input::clean($data);
  if(strlen(json_encode($data,JSON_THROW_ON_ERROR))>1048576)throw new \InvalidArgumentException('INPUT_TOO_LARGE');
 }
 /** Shared transport-independent guard; does not enable source normalization. */
 public static function validateSuppliedData(array $data):void {self::basic($data);}
 public static function normalize(string $service,array $data):array {
  self::basic($data);
  // Carry page controls separately. Never let them override native provider metadata.
  if(array_key_exists('factor_context',$data)){
   $controls=$data['factor_context'];
   if(!in_array($service,['ga4','gsc','gsc_queries','backlinks'],true)||!is_array($controls)
      ||array_key_exists('_groq_import',$data))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
   unset($data['factor_context']);
   $normalized=self::normalize($service,$data);
   if(!isset($normalized['rows'])||array_key_exists('factor_context',$normalized))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
   $normalized['factor_context']=$controls;
   self::basic($normalized);
   return $normalized;
  }
  if(array_key_exists('_groq_import',$data)){require_once __DIR__.'/../AI/GroqImportReceipt.php';\AIVisiory\AI\GroqImportReceipt::validate($data,$service);return $data;}
  if(in_array($data['provider']??null,['google_gsc','google_ga4'],true)&&array_diff(array_keys($data),['provider','period','request_context','response','_input_origin']))throw new \InvalidArgumentException('SOURCE_ENVELOPE_CONFLICT');
  if(array_key_exists('_csv',$data)&&array_diff(array_keys($data),['_csv','_csv_context','_input_origin']))throw new \InvalidArgumentException('SOURCE_ENVELOPE_CONFLICT');
  if(array_key_exists('url_inventory',$data)&&$service!=='technical_seo')throw new \InvalidArgumentException('URL_INVENTORY_BRANCH_CONFLICT');
  if(array_key_exists('site_graph',$data)&&$service!=='technical_seo')throw new \InvalidArgumentException('GRAPH_BRANCH_CONFLICT');
  $normalized=NativeImport::normalize($service,$data);if($normalized!==$data)self::basic($normalized);ServiceBranchContracts::validate($service,$normalized);self::modes($service,$normalized);if(in_array($service,['metadata','content'],true))HtmlServiceInput::validate($normalized);return $normalized;
 }
 private static function modes(string $service,array $data):void {
  if($service==='monitoring'&&array_key_exists('schedule',$data)&&array_intersect(array_keys($data),['readings','observed_at']))throw new \InvalidArgumentException('MONITORING_BRANCH_CONFLICT');
  if($service==='pagespeed'&&(($data['kind']??null)==='field_samples'&&array_key_exists('lighthouse_performance',$data)||($data['kind']??null)==='lab'&&array_intersect(array_keys($data),['lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms'])))throw new \InvalidArgumentException('PERFORMANCE_BRANCH_CONFLICT');
  if(!array_key_exists('html',$data))return;
  if(!in_array($service,self::HTML_SERVICES,true))throw new \InvalidArgumentException('SERVICE_DOES_NOT_ACCEPT_HTML');
  if($service==='mobile'&&array_intersect(array_keys($data),['observed_at','viewport_width','content_width']))throw new \InvalidArgumentException('MOBILE_BRANCH_CONFLICT');
  if($service==='search_intent'&&array_intersect(array_keys($data),['provider','model','facts','suggestions']))throw new \InvalidArgumentException('INTENT_BRANCH_CONFLICT');
  if(!is_string($data['html']))throw new \InvalidArgumentException('INVALID_HTML');
 }
}
