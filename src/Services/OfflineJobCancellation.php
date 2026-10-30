<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/MySqlOfflineJobRepository.php';
require_once __DIR__.'/../Finance/OfflineJobPostRun.php';
/** Cancellation is safe only before dispatch. A crash after rejection is recoverable. */
final class OfflineJobCancellation {
 public static function cancel(\PDO $db,int $user,int $project,string $job):array {
  $record=MySqlOfflineJobRepository::read($db,$user,$project,$job);
  if($record===null)throw new \DomainException('JOB_NOT_FOUND');
  if($record['status']!=='REJECTED'){
   if(!in_array($record['status'],['CREATED','VALIDATED'],true))throw new \DomainException('JOB_NOT_CANCELLABLE');
   // Revision lock resolves a concurrent worker claim; never releases a RUNNING job.
   $record=MySqlOfflineJobRepository::advance($db,$user,$project,$job,$record['revision'],'REJECTED','USER_CANCELLED');
  }
  $billing=\AIVisiory\Finance\OfflineJobPostRun::afterRun($db,$user,$project,$job,'REJECTED');
  return ['job'=>$record,'billing'=>$billing];
 }
}
