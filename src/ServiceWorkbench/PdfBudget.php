<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/ReportBudget.php';
/** Bound rendered lines without truncating the maximum accepted local decline. */
final class PdfBudget {
 public const DEFAULT_LINES=5000,DECLINE_LINES=25000;
 public static function limit(array $report):int{
  $provider=isset($report['detail']['provider_execution']);
  if(ReportBudget::isLocalSearch((string)($report["service"]??""),$report))return 50000;
  $legacy=!$provider&&($report['service']??null)==='decline_detection'&&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)&&in_array($report['version']??null,['decline-safe-integers-20261113','decline-evidence-advice-20261113'],true);
  if(ReportBudget::isContentDecline((string)($report['service']??''),$report,$provider))return self::DECLINE_LINES;
  return $legacy||ReportBudget::isCurrentLocalDecline((string)($report['service']??''),$report,$provider)?self::DECLINE_LINES:self::DEFAULT_LINES;
 }
 public static function assertFits(array $report,int $lines):void{
  if($lines<0||$lines>self::limit($report))throw new \InvalidArgumentException('PDF_TOO_LARGE');
 }
}
