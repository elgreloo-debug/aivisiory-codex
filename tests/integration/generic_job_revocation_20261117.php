<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Services/OfflineJobQueue.php';
require_once __DIR__.'/../../src/Services/OfflineJobResultStore.php';
use AIVisiory\Services\{OfflineJobQueue as Q,MySqlOfflineJobRepository as R,OfflineJobLifecycle as L,OfflineJobResultStore as S};
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$n=0;
function gjr(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
try{
 foreach(['project_memberships','tenant_memberships'] as $membership){
  $id='generic-'.bin2hex(random_bytes(8));$job=R::create($db,$u,$p,L::create($id,'keyword_research'));
  $where=$membership==='project_memberships'?'tenant_id=? AND user_id=? AND project_id=?':'tenant_id=? AND user_id=?';$args=[$f->tenant,$u];if($membership==='project_memberships')$args[]=$p;
  foreach(['enqueue','claim','complete'] as $stage){
   $db->prepare('UPDATE '.$membership.' SET revoked_at=UTC_TIMESTAMP() WHERE '.$where)->execute($args);
   try{
    match($stage){'enqueue'=>Q::enqueue($db,$u,$p,$id,['synthetic'=>true]),'claim'=>Q::claim($db,$u,$p,$id),'complete'=>S::complete($db,$u,$p,$id,$job['revision'],['test_only'=>true])};
    throw new LogicException('REVOKED_GENERIC_'.$stage.'_ACCEPTED');
   }catch(RuntimeException $e){gjr($e->getMessage()==='FORBIDDEN','denied '.$stage);}
   gjr(!$db->inTransaction(),'rolled back '.$stage);gjr(R::read($db,$u,$p,$id)===$job,'snapshot unchanged '.$stage);gjr(S::read($db,$u,$p,$id)===null,'no result '.$stage);
   if($stage==='enqueue'){$q=$db->prepare('SELECT COUNT(*) FROM offline_analysis_job_inputs WHERE user_id=? AND project_id=? AND job_id=?');$q->execute([$u,$p,$id]);gjr((int)$q->fetchColumn()===0,'denied enqueue stores no input');}
   $db->prepare('UPDATE '.$membership.' SET revoked_at=NULL WHERE '.$where)->execute($args);
   $job=match($stage){'enqueue'=>Q::enqueue($db,$u,$p,$id,['synthetic'=>true]),'claim'=>Q::claim($db,$u,$p,$id)['record'],'complete'=>S::complete($db,$u,$p,$id,$job['revision'],['test_only'=>true])};
   gjr($job['status']===match($stage){'enqueue'=>'VALIDATED','claim'=>'RUNNING','complete'=>'SUCCEEDED'},'restoration '.$stage);
  }
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Generic durable enqueue/claim/result commit;both tenant/project revocation,rollback,no input/result side effects,explicit restoration;no billing/provider']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();
 foreach(['project_memberships','tenant_memberships'] as $t)$db->prepare('UPDATE '.$t.' SET revoked_at=NULL WHERE tenant_id=? AND user_id=?')->execute([$f->tenant,$u]);
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $t)$db->prepare('DELETE FROM '.$t.' WHERE project_id=?')->execute([$p]);$f->cleanup();
}
