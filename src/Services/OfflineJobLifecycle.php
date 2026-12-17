<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Pure, non-billable state transitions for local verified jobs. Persistence and wallet settlement are external responsibilities. */
final class OfflineJobLifecycle {
 private const TRANSITIONS=[
  'CREATED'=>['VALIDATED','REJECTED'],
  'VALIDATED'=>['RUNNING','REJECTED'],
  'RUNNING'=>['SUCCEEDED','FAILED'],
  'SUCCEEDED'=>[], 'FAILED'=>[], 'REJECTED'=>[],
 ];
 public static function create(string $jobId,string $service):array {
  if(!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$service))throw new \InvalidArgumentException('INVALID_JOB_IDENTITY');
  return ['job_id'=>$jobId,'service'=>$service,'status'=>'CREATED','revision'=>0,'billable'=>false,'events'=>[['revision'=>0,'status'=>'CREATED']]];
 }
 /** Verify the complete event chain before accepting a transition or persisting a snapshot. */
 public static function validate(array $record):void {
  if(!is_string($record['job_id']??null)||!is_string($record['service']??null))throw new \InvalidArgumentException('INVALID_JOB_RECORD');
  self::create($record['job_id'],$record['service']);
  if(($record['billable']??null)!==false||!is_int($record['revision']??null)||!is_array($record['events']??null)||!array_is_list($record['events']))throw new \InvalidArgumentException('INVALID_JOB_RECORD');
  $events=$record['events'];
  if(count($events)<1||count($events)>4||count($events)!==$record['revision']+1)throw new \InvalidArgumentException('INVALID_JOB_HISTORY');
  $previous=null;
  foreach($events as $i=>$event){
   if(!is_array($event)||!is_int($event['revision']??null)||$event['revision']!==$i||!is_string($event['status']??null)||!isset(self::TRANSITIONS[$event['status']]))throw new \InvalidArgumentException('INVALID_JOB_HISTORY');
   if($i===0){if($event['status']!=='CREATED'||array_keys($event)!==['revision','status'])throw new \InvalidArgumentException('INVALID_JOB_HISTORY');}
   else {
    if(!in_array($event['status'],self::TRANSITIONS[$previous],true))throw new \InvalidArgumentException('INVALID_JOB_HISTORY');
    $keys=array_keys($event);
    if($keys!==['revision','status']&&$keys!==['revision','status','error'])throw new \InvalidArgumentException('INVALID_JOB_HISTORY');
    if(isset($event['error'])&&(!in_array($event['status'],['FAILED','REJECTED'],true)||!is_string($event['error'])||!preg_match('/^[A-Z_]{1,80}$/D',$event['error'])))throw new \InvalidArgumentException('INVALID_JOB_HISTORY');
   }
   $previous=$event['status'];
  }
  if(($record['status']??null)!==$previous)throw new \InvalidArgumentException('INVALID_JOB_HISTORY');
 }
 public static function advance(array $record,string $next,?string $error=null):array {
  self::validate($record);
  $status=$record['status']??null;
  if(!is_string($status)||!isset(self::TRANSITIONS[$status])||!in_array($next,self::TRANSITIONS[$status],true))throw new \DomainException('INVALID_JOB_TRANSITION');
  if(!is_int($record['revision']??null)||$record['revision']<0||!is_array($record['events']??null)||($record['billable']??null)!==false)throw new \InvalidArgumentException('INVALID_JOB_RECORD');
  if($error!==null && (!in_array($next,['FAILED','REJECTED'],true)||!preg_match('/^[A-Z_]{1,80}$/D',$error)))throw new \InvalidArgumentException('INVALID_JOB_ERROR');
  if(($record['stop_state']??null)==='REQUESTED')throw new \DomainException('STOP_REQUESTED');
  unset($record['stop_state'],$record['stop_until']);
  $record['revision']++;
  $record['status']=$next;
  $event=['revision'=>$record['revision'],'status'=>$next];
  if($error!==null)$event['error']=$error;
  $record['events'][]=$event;
  return $record;
 }
 /** Optimistic-concurrency boundary for persistence adapters. The caller must still
  * enforce the expected revision atomically in its database UPDATE transaction.
  */
 public static function advanceIfRevision(array $record,int $expectedRevision,string $next,?string $error=null):array {
  self::validate($record);
  if($expectedRevision<0||$record['revision']!==$expectedRevision)throw new \DomainException('STALE_JOB_REVISION');
  return self::advance($record,$next,$error);
 }
 /** A stable, bounded persistence snapshot. Reject unserializable/oversized payloads
  * instead of silently truncating audit history or exposing internal PHP objects.
  */
 public static function encodeSnapshot(array $record,int $maxBytes=1048576):string {
  self::validate($record);
  if($maxBytes<256||$maxBytes>10485760)throw new \InvalidArgumentException('INVALID_SNAPSHOT_LIMIT');
  try {$json=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
  catch(\JsonException $e){throw new \InvalidArgumentException('INVALID_SNAPSHOT_DATA',0,$e);}
  if(strlen($json)>$maxBytes)throw new \LengthException('JOB_SNAPSHOT_TOO_LARGE');
  return $json;
 }
 public static function decodeSnapshot(string $json,int $maxBytes=1048576):array {
  if($maxBytes<256||$maxBytes>10485760)throw new \InvalidArgumentException('INVALID_SNAPSHOT_LIMIT');
  if(strlen($json)>$maxBytes)throw new \LengthException('JOB_SNAPSHOT_TOO_LARGE');
  try {$record=json_decode($json,true,32,JSON_THROW_ON_ERROR);}
  catch(\JsonException $e){throw new \InvalidArgumentException('INVALID_SNAPSHOT_JSON',0,$e);}
  if(!is_array($record)||array_is_list($record))throw new \InvalidArgumentException('INVALID_SNAPSHOT_JSON');
  self::validate($record);
  return $record;
 }
 /** Wrap the verified batch executor without touching money, MySQL, external APIs or inventing results. */
 public static function executeBatch(OfflineServiceGateway $gateway,array $jobs):array {
  // Validate the entire batch before executing any item; the gateway owns the authoritative validation.
  if($jobs===[]||count($jobs)>50||!array_is_list($jobs))throw new \InvalidArgumentException('INVALID_BATCH_SIZE');
  $seen=[];
  foreach($jobs as $job){
   if(!is_array($job)||!isset($job['job_id'],$job['service'],$job['input'])||!is_string($job['job_id'])||!is_string($job['service'])||!is_array($job['input'])||array_diff(array_keys($job),['job_id','service','input','fixture'])|| (array_key_exists('fixture',$job)&&$job['fixture']!==null&&!is_array($job['fixture'])))throw new \InvalidArgumentException('INVALID_BATCH_JOB');
   self::create($job['job_id'],$job['service']);
   if(isset($seen[$job['job_id']]))throw new \InvalidArgumentException('DUPLICATE_JOB_ID');
   $seen[$job['job_id']]=true;
  }
  $batch=$gateway->executeVerifiedBatch($jobs);
  $records=[];
  foreach($batch['jobs'] as $result){
   $record=self::create($result['job_id'],$result['service']);
   $record=self::advance($record,'VALIDATED');
   if($result['status']==='SUCCEEDED'){
    $record=self::advance($record,'RUNNING');
    $record=self::advance($record,'SUCCEEDED');
    $record['result']=$result['result'];
   }else{
    $record=self::advance($record,'REJECTED','SERVICE_EXECUTION_REJECTED');
    $record['error']=$result['error'];
   }
   $records[]=$record;
  }
  return ['execution_kind'=>'OFFLINE_JOB_LIFECYCLE','billable'=>false,'total'=>$batch['total'],'succeeded'=>$batch['succeeded'],'rejected'=>$batch['rejected'],'jobs'=>$records];
 }
}
