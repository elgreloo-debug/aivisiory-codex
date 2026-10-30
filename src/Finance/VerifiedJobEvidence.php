<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Deterministic, server-side evidence digest; never accepts client assertions of billability. */
final class VerifiedJobEvidence {
 public static function digest(array $job,array $result):string {
  foreach(['user_id','project_id','job_id','service_id','status','revision'] as $key)
   if(!array_key_exists($key,$job))throw new \DomainException('INCOMPLETE_JOB_EVIDENCE');
  if($job['status']!=='SUCCEEDED'||(int)$job['revision']<1)throw new \DomainException('JOB_NOT_SUCCESSFUL');
  if((int)$job['user_id']<1||(int)$job['project_id']<1||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',(string)$job['job_id']))throw new \DomainException('INVALID_JOB_SCOPE');
  $json=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  if(strlen($json)>1048576)throw new \LengthException('RESULT_TOO_LARGE');
  return hash('sha256',json_encode(['scope'=>[(int)$job['user_id'],(int)$job['project_id'],(string)$job['job_id']], 'service'=>(string)$job['service_id'],'revision'=>(int)$job['revision'],'result_sha256'=>hash('sha256',$json)],JSON_THROW_ON_ERROR));
 }
 /** Read-only verification of committed result and job row, scoped to tenant. */
 public static function inspect(\PDO $db,int $userId,int $projectId,string $jobId):array {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('MYSQL_REQUIRED');
  if($userId<1||$projectId<1||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new \InvalidArgumentException('INVALID_JOB_SCOPE');
  $sql='SELECT j.user_id,j.project_id,j.job_id,j.service_id,j.status,j.revision,j.snapshot_json,r.result_json,l.operation_id FROM offline_analysis_jobs j INNER JOIN offline_analysis_job_results r ON r.user_id=j.user_id AND r.project_id=j.project_id AND r.job_id=j.job_id INNER JOIN offline_job_billing_links l ON l.user_id=j.user_id AND l.project_id=j.project_id AND l.job_id=j.job_id WHERE j.user_id=? AND j.project_id=? AND j.job_id=? AND j.status=?';
  $q=$db->prepare($sql);$q->execute([$userId,$projectId,$jobId,'SUCCEEDED']);$job=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$job)throw new \DomainException('VERIFIED_RESULT_NOT_FOUND');
  if(strlen((string)$job['result_json'])>1048576)throw new \DomainException('RESULT_TOO_LARGE');
  $snapshot=json_decode((string)$job['snapshot_json'],true,64,JSON_THROW_ON_ERROR);
  if(!is_array($snapshot)||($snapshot['revision']??null)!==(int)$job['revision']||($snapshot['status']??null)!=='SUCCEEDED'||($snapshot['service']??null)!==$job['service_id'])throw new \DomainException('JOB_SNAPSHOT_MISMATCH');
  $result=json_decode((string)$job['result_json'],true,64,JSON_THROW_ON_ERROR);
  if(!is_array($result))throw new \DomainException('RESULT_INVALID');
  return ['operation_id'=>(int)$job['operation_id'],'evidence_sha256'=>self::digest($job,$result),'result_verified'=>true,'charge_authorized'=>false];
 }
}
