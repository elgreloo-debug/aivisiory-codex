<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Offline worker access boundary; historical name retained for callers.
 * Generic: membership -> job; report-bound: membership -> report -> job. */
final class ReportJobAccess {
 public static function lock(\PDO $db,int $user,int $project,string $job):void {
  if(!$db->inTransaction())throw new \LogicException('REPORT_ACCESS_TRANSACTION_REQUIRED');
  require_once __DIR__.'/../Security.php';
  if(!str_starts_with($job,'report-')){
   $q=$db->prepare('SELECT tenant_id FROM projects WHERE id=?');$q->execute([$project]);$tenant=$q->fetchColumn();
   if($tenant===false)throw new \RuntimeException('FORBIDDEN');
   \AIVisiory\Security\Security::lockProjectAccess($db,(int)$tenant,$user,$project);
   return;
  }
  if(!preg_match('/^report-([1-9][0-9]{0,18})$/D',$job,$m)||filter_var($m[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new \DomainException('JOB_NOT_FOUND');
  $q=$db->prepare('SELECT tenant_id FROM service_runs WHERE id=? AND project_id=? AND user_id=?');$q->execute([(int)$m[1],$project,$user]);$tenant=$q->fetchColumn();
  if($tenant===false)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
  \AIVisiory\Security\Security::lockProjectAccess($db,(int)$tenant,$user,$project);
  $q=$db->prepare('SELECT tenant_id,service_id,analyzer_version FROM service_runs WHERE id=? AND project_id=? AND user_id=? FOR UPDATE');$q->execute([(int)$m[1],$project,$user]);
  $report=$q->fetch(\PDO::FETCH_ASSOC);if(!$report||(int)$report['tenant_id']!==(int)$tenant)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
  require_once __DIR__.'/../ServiceWorkbench/DeclineMethods.php';
  if($report['service_id']==='decline_detection'&&\AIVisiory\ServiceWorkbench\DeclineMethods::isLegacy($report['analyzer_version']))throw new \DomainException('REPORT_METHOD_CHANGED');
 }
}
