<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Validate internally generated reports before durable persistence. */
final class PageReportIntegrity {
 public static function validate(array $report):void {
  if(($report['source']??null)!=='LIVE_HTML')throw new \InvalidArgumentException('INVALID_REPORT_SOURCE');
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
 }
}
