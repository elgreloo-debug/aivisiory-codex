<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{OfflineJobQueue as Queue,MySqlOfflineJobRepository as Repo,OfflineJobResultStore as Results};
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$n=0;$profiles=[];
function revocationCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 foreach(['project_memberships','tenant_memberships'] as $membership){
  $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];$saved=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,bin2hex(random_bytes(16)));$id=$saved['report_id'];$source=Store::get($db,$f->tenant,$u,$p,$id);$job=JobBridge::prepare($db,$f->tenant,$u,$p,$id,$data);
  $claim=Queue::claim($db,$u,$p,$job['job_id']);$running=$claim['record'];$result=JobBridge::execute($running,$claim['input'],$p);
  $where=$membership==='project_memberships'?'tenant_id=? AND user_id=? AND project_id=?':'tenant_id=? AND user_id=?';$args=[$f->tenant,$u];if($membership==='project_memberships')$args[]=$p;
  // A concurrent revocation must serialize with the protected commit boundary.
  $peer=AIVisiory\Infrastructure\Db::connect();$peer->exec('SET SESSION innodb_lock_wait_timeout=1');
  $db->beginTransaction();
  try {
   AIVisiory\Services\ReportJobAccess::lock($db,$u,$p,$job['job_id']);
   try{$peer->prepare('UPDATE '.$membership.' SET revoked_at=UTC_TIMESTAMP() WHERE '.$where)->execute($args);throw new LogicException('REVOCATION_BYPASSED_LOCK');}
   catch(PDOException $e){revocationCheck((int)($e->errorInfo[1]??0)===1205,'membership revocation waits for protected commit');}
  }finally{if($db->inTransaction())$db->rollBack();}
  $peer=null;
  $db->prepare('UPDATE '.$membership.' SET revoked_at=UTC_TIMESTAMP() WHERE '.$where)->execute($args);
  try{Results::complete($db,$u,$p,$job['job_id'],$running['revision'],$result);throw new LogicException('REVOKED_RUNNING_RESULT_COMMITTED');}catch(RuntimeException $e){revocationCheck($e->getMessage()==='FORBIDDEN','revoked user must not commit report result');}
  revocationCheck(Repo::read($db,$u,$p,$job['job_id'])===$running,'denial keeps RUNNING state/revision');revocationCheck(Results::read($db,$u,$p,$job['job_id'])===null,'no result');revocationCheck(!$db->inTransaction(),'denial rolls back');
  $db->prepare('UPDATE '.$membership.' SET revoked_at=NULL WHERE '.$where)->execute($args);
  $done=Results::complete($db,$u,$p,$job['job_id'],$running['revision'],$result);revocationCheck($done['status']==='SUCCEEDED','authorized restoration commits same computed result');revocationCheck(Results::read($db,$u,$p,$job['job_id'])['metrics']['alerts']===1,'literal result after restore');revocationCheck(Store::get($db,$f->tenant,$u,$p,$id)===$source,'source immutable');
  try{Results::complete($db,$u,$p,$job['job_id'],$running['revision'],$result);throw new LogicException('DUPLICATE_RESULT');}catch(DomainException $e){revocationCheck($e->getMessage()==='JOB_NOT_RUNNING','duplicate completion denied');}
  $profiles[]=$membership;
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'Report job membership revocation between claim and commit;no result/unchanged RUNNING state;explicit retry after restoration;not cancellation or linked finance acceptance']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();
 foreach(['project_memberships','tenant_memberships'] as $table)$db->prepare('UPDATE '.$table.' SET revoked_at=NULL WHERE tenant_id=? AND user_id=?')->execute([$f->tenant,$u]);
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$f->cleanup();
}
