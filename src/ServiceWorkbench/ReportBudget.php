<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Services/LocalDataProcessors.php';
/** Storage bytes, distinct from input/file limits. No truncation of accepted reports. */
final class ReportBudget {
 public const DEFAULT_BYTES=524288,DECLINE_BYTES=2097152;
 public static function isCurrentLocalDecline(string $service,array $report,bool $providerExecution=false):bool{
  return !$providerExecution&&$service==='decline_detection'&&($report['service']??null)===$service
   &&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)
   &&($report['version']??null)===\AIVisiory\Services\LocalDataProcessors::DECLINE_VERSION;
 }
 public static function isContentDecline(string $service,array $report,bool $providerExecution=false):bool{
  return !$providerExecution&&$service==='decline_detection'&&($report['service']??null)===$service&&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)&&($report['version']??null)==='decline-content-daily-20261115'&&is_array($report['detail']['content_context']??null);
 }
 public static function limit(string $service,array $report,bool $providerExecution=false):int{
  if(self::isContentDecline($service,$report,$providerExecution))return 6291456;
  return self::isCurrentLocalDecline($service,$report,$providerExecution)?self::DECLINE_BYTES:self::DEFAULT_BYTES;
 }
 public static function assertFits(string $service,array $report,string $json,bool $providerExecution=false):void{
  if(strlen($json)>self::limit($service,$report,$providerExecution))throw new \InvalidArgumentException('REPORT_TOO_LARGE');
 }
}
