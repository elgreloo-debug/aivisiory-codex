<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/BacklinkScope.php';
require_once __DIR__.'/../Services/LocalDataProcessors.php';
/** Storage bytes, distinct from input/file limits. No truncation of accepted reports. */
final class ReportBudget {
 public const DEFAULT_BYTES=524288,DECLINE_BYTES=2097152;
 public static function isCurrentLocalDecline(string $service,array $report,bool $providerExecution=false):bool{
  return !$providerExecution&&$service==='decline_detection'&&($report['service']??null)===$service
   &&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)
   &&DeclineMethods::isGeneric($report['version']??null);
 }
 public static function isContentDecline(string $service,array $report,bool $providerExecution=false):bool{
  return !$providerExecution&&$service==='decline_detection'&&($report['service']??null)===$service&&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)&&DeclineMethods::isContent($report['version']??null)&&is_array($report['detail']['content_context']??null);
 }
 // A single disclosed query can appear in detail, signals and localized recommendations.
 public const SEARCH_BYTES=6291456;
 public static function isLocalSearch(string $service,array $report):bool{
  $detail=$report['detail']??[];
  $rows=$detail['rows_checked']??null;
  return in_array($service,['ctr_opportunities','ranking_opportunities'],true)
   &&($report['service']??null)===$service
   &&($report['version']??null)==='service-workbench-20261105-html'
   &&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)
   &&!isset($detail['provider_execution'])&&($detail['method']??null)==='HEURISTIC_NOT_FORECAST'
   &&is_int($rows)&&$rows>=1&&$rows<=1000
   &&is_array($detail['opportunities']??null)&&count($detail['opportunities'])<=$rows;
 }
 public static function limit(string $service,array $report,bool $providerExecution=false):int{
  if(!$providerExecution&&self::isLocalSearch($service,$report))return self::SEARCH_BYTES;
  // A bounded 1 MiB input can repeat anchors in detail, checks and observations.
  if(!$providerExecution&&$service==='backlinks'&&($report['service']??null)===$service
   &&($report['version']??null)===BacklinkScope::VERSION
   &&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)
   &&!isset($report['detail']['provider_execution']))return 4194304;
  if(self::isContentDecline($service,$report,$providerExecution))return 6291456;
  return self::isCurrentLocalDecline($service,$report,$providerExecution)?self::DECLINE_BYTES:self::DEFAULT_BYTES;
 }
 public static function assertFits(string $service,array $report,string $json,bool $providerExecution=false):void{
  if(strlen($json)>self::limit($service,$report,$providerExecution))throw new \InvalidArgumentException('REPORT_TOO_LARGE');
 }
}
