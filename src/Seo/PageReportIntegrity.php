<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Validate internally generated reports before durable persistence. */
final class PageReportIntegrity {
 public static function validate(array $report):void {
  if(!in_array($report['source']??null,['LIVE_HTML','HTTP_STATUS_ONLY'],true))throw new \InvalidArgumentException('INVALID_REPORT_SOURCE');
  if(!isset($report['url'])||!is_string($report['url'])||!filter_var($report['url'],FILTER_VALIDATE_URL))throw new \InvalidArgumentException('INVALID_REPORT_URL');
  $parts=parse_url($report['url']);
  if(!is_array($parts)||!in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||!filter_var((string)$parts['host'],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)||isset($parts['port'])&&($parts['port']<1||$parts['port']>65535))throw new \InvalidArgumentException('INVALID_REPORT_URL');
  if(filter_var($parts['host'],FILTER_VALIDATE_IP))throw new \InvalidArgumentException('INVALID_REPORT_URL');
  if(!isset($report['http_status'])||!is_int($report['http_status'])||$report['http_status']<100||$report['http_status']>599)throw new \InvalidArgumentException('INVALID_HTTP_STATUS');
  $checks=$report['checks']??null;
  if(!is_array($checks)||!array_is_list($checks)||count($checks)<1||count($checks)>100)throw new \InvalidArgumentException('INVALID_REPORT_CHECKS');
  $seen=[];$issues=0;$passed=0;
  foreach($checks as $check){
   if(!is_array($check)||!is_string($check['id']??null)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$check['id'])||isset($seen[$check['id']]))throw new \InvalidArgumentException('INVALID_CHECK_ID');
   $seen[$check['id']]=true;
   if(($check['status']??null)==='ISSUE')$issues++;
   elseif(($check['status']??null)==='PASS')$passed++;
   else throw new \InvalidArgumentException('INVALID_CHECK_STATUS');
   if(!is_string($check['evidence']??null))throw new \InvalidArgumentException('INVALID_CHECK_EVIDENCE');
  }
  if(($report['issues']??null)!==$issues||($report['passed']??null)!==$passed||($report['checks_total']??null)!==count($checks))throw new \InvalidArgumentException('REPORT_COUNT_MISMATCH');
  // Legacy PageAnalyzer reports have no canonical section. Pipeline reports
  // must keep their HTTP check, provenance and A01 observation together.
  if($report['source']==='HTTP_STATUS_ONLY'||array_key_exists('canonical_factor_report',$report)||array_key_exists('data_provenance',$report)
     ||array_key_exists('factor_coverage_summary',$report)){
   self::validateHttpEvidence($report);
   self::validateCaptureTime($report);
  }
 }
 public static function validateCaptureTime(array $report):void {
  $origin=$report['data_provenance']??[];
  if(!is_array($origin)||!array_key_exists('http_observed_at',$origin))return;
  $at=$origin['http_observed_at'];
  $format='Y-m-d\TH:i:s\Z';
  $date=is_string($at)&&strlen($at)===20?\DateTimeImmutable::createFromFormat('!'.$format,$at,new \DateTimeZone('UTC')):false;
  $checked=$report['checked_at']??null;
  if(!in_array($origin['page_html']??null,['CAPTURE_BOUND_HTML','NOT_ANALYZED'],true)||!$date||$date->format($format)!==$at
     ||!is_string($checked)||$date->getTimestamp()>min(time(),(int)strtotime($checked))){
   throw new \InvalidArgumentException('INVALID_CAPTURE_TIME');
  }
 }
 private static function validateHttpEvidence(array $report):void {
  $catalog=$report['canonical_factor_report']??null;
  $item=$catalog['factors']['A01']??null;
  $origin=$report['data_provenance']['page_html']??null;
  $only=$report['source']==='HTTP_STATUS_ONLY';
  if($only&&($origin!=='NOT_ANALYZED'||$report['http_status']<400||$report['checks_total']!==1
     ||!isset($report['data_provenance']['http_observed_at'])||($catalog['measured_count']??null)!==1
     ||($report['factor_coverage_summary']['measured_total']??null)!==1)){
   throw new \InvalidArgumentException('INVALID_HTTP_ONLY_REPORT');
  }
  $captured=$only||$origin==='CAPTURE_BOUND_HTML';
  $status=$report['http_status'];
  $success=$status>=200&&$status<300;
  $check=array_column($report['checks'],null,'id')['http_status']??null;
  if(($check['status']??null)!==($success?'PASS':'ISSUE')||($check['evidence']??null)!=='HTTP '.$status
     ||($item['factor_id']??null)!=='A01'||(!$captured&&$origin!=='SUPPLIED_HTML')
     ||($catalog['sources']??null)!==($only?['HTTP_CAPTURE']:($captured?['HTML_ONLY','HTTP_CAPTURE']:['HTML_ONLY']))){
   throw new \InvalidArgumentException('INCONSISTENT_HTTP_EVIDENCE');
  }
  $evidence=$item['evidence']??null;
  if(!$captured){
   if(($item['status']??null)!=='NOT_MEASURED'||!array_key_exists('source',$item)
      ||$item['source']!==null||$evidence!==[]){
    throw new \InvalidArgumentException('UNSUPPORTED_A01_MEASUREMENT');
   }
   return;
  }
  $count=$evidence['response_count']??null;
  if(($item['source']??null)!=='HTTP_CAPTURE'||($item['status']??null)!==($success?'OBSERVED':'NEEDS_REVIEW')
     ||($evidence['final_status']??null)!==$status||($evidence['terminal_success']??null)!==$success
     ||!is_int($count)||$count<1||$count>20){
   throw new \InvalidArgumentException('INCONSISTENT_A01_MEASUREMENT');
  }
 }
}
