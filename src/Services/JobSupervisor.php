<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/OfflineJobStop.php';
require_once __DIR__.'/OfflineWorkerLimits.php';require_once __DIR__.'/ProcessDeadline.php';require_once __DIR__.'/OfflineJobRunner.php';require_once __DIR__.'/../Finance/OfflineJobPostRun.php';
/** One local PHP child per claimed job. No external dispatch or automatic retry. */
final class JobSupervisor {
 public static function run(\PDO $db,int $user,int $project,string $job,int $seconds=60):array {
  $command=OfflineWorkerLimits::command(__DIR__.'/../../scripts/run_claimed_job.php',[(string)$user,(string)$project,$job,'--report-connection']);
  return self::runWithTrustedCommand($db,$user,$project,$job,$seconds,$command,true);
 }
 /** Internal/test boundary only. Command is server-owned, never HTTP input. Custom commands supply their own memory policy; the deadline is shared. */
 public static function runWithTrustedCommand(\PDO $db,int $user,int $project,string $job,int $seconds,array $command,bool $requireChildConnection=false):array {
  $seconds=OfflineWorkerLimits::seconds($seconds);
  $connection=(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn();
  $childConnection=null;$guardReason='DEPENDENCY_UNAVAILABLE';
  $q=$db->prepare('SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?');$q->execute([$user,$project,$job]);
  $claimed=$q->fetchColumn()!==false?\AIVisiory\Finance\OfflineJobStart::claim($db,$user,$project,$job):OfflineJobQueue::claim($db,$user,$project,$job);
  $watch=PHP_OS_FAMILY==='Linux';
  if($watch){
   try{OfflineJobStop::arm($db,$user,$project,$job,$seconds);}
   catch(\Throwable $e){return ['job_id'=>$job,'status'=>'RUNNING','stop_confirmed'=>true,'recovery'=>'MANUAL_REVIEW','reason'=>'SUPERVISION_UNAVAILABLE'];}
  }
  $started=hrtime(true);
  // This invocation owns the exclusive VALIDATED -> RUNNING transition before spawning.
  try{$process=ProcessDeadline::run($command,$seconds,'',static function(string $stdout)use($watch,$job,$connection,$requireChildConnection,$started,$user,$project,&$childConnection,&$guardReason):bool{
   if($requireChildConnection&&$childConnection===null){
    if(preg_match('/^AIVISIORY_CHILD_DB ([1-9][0-9]{0,19})\n/D',$stdout,$m))$childConnection=$m[1];
    elseif((hrtime(true)-$started)/1e9>=3)return false;
   }
   $ids=[(string)$connection];if($childConnection!==null)$ids[]=$childConnection;
   $probe=OfflineWorkerLimits::command(__DIR__.'/../../scripts/probe_mysql_connection.php',array_merge($watch?['--watch-job',$job]:[],$ids,['--scope',(string)$user,(string)$project]));
   $r=ProcessDeadline::run($probe,2);if($r['stop_confirmed']&&!$r['timed_out']&&$r['exit_code']===3)$guardReason='ACCESS_REVOKED';
   if($r['stop_confirmed']&&!$r['timed_out']&&$r['exit_code']===4)$guardReason='STOP_REQUESTED';
   return $r['stop_confirmed']&&!$r['timed_out']&&$r['exit_code']===0;
  });}
  catch(\Throwable $e){$process=['timed_out'=>false,'stop_confirmed'=>$e->getMessage()==='WORKER_NOT_STARTED','exit_code'=>-1,'pid'=>null];}
  // Dependency loss or access revocation is not permission to retry/settle.
  // Keep the durable RUNNING hold until an operator reconciles the confirmed child stop.
  if(($process['guard_failed']??false)&&$guardReason!=='STOP_REQUESTED')return ['job_id'=>$job,'status'=>'RUNNING','stop_confirmed'=>$process['stop_confirmed'],'recovery'=>'MANUAL_REVIEW','reason'=>$guardReason,'child_connection_reported'=>$childConnection!==null];
  if(!$process['stop_confirmed'])return ['job_id'=>$job,'status'=>'RUNNING','stop_confirmed'=>false,'recovery'=>'MANUAL_REVIEW'];
  try{$record=OfflineJobStop::finish($db,$user,$project,$job,$process['timed_out']);}
  catch(\Throwable $e){return ['job_id'=>$job,'status'=>'RUNNING','stop_confirmed'=>true,'recovery'=>'MANUAL_REVIEW','reason'=>'RECONCILIATION_REQUIRED'];}
  // If completion won the deadline race, honor its committed result. Never overwrite it.
  $billing=\AIVisiory\Finance\OfflineJobPostRun::afterRun($db,$user,$project,$job,$record['status']);
  return ['job_id'=>$job,'status'=>$record['status'],'timed_out'=>$process['timed_out'],'stop_confirmed'=>true,'exit_code'=>$process['exit_code'],'billing'=>$billing];
 }
}
