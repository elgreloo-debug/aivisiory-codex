<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge,Pdf};
use AIVisiory\Services\{JobSupervisor,MySqlOfflineJobRepository as Repo,OfflineJobResultStore as Results};
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$n=0;$profiles=[];
function revocationCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 foreach([false,true] as $daily)foreach([false,true] as $imported)
 foreach(['project_memberships','tenant_memberships'] as $membership){
  $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
  if($daily)$data['content_context']=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
  if($imported)$data['_input_origin']='USER_IMPORTED';
  $saved=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,bin2hex(random_bytes(16)));$id=$saved['report_id'];$source=Store::get($db,$f->tenant,$u,$p,$id);$job=JobBridge::prepare($db,$f->tenant,$u,$p,$id,$data);
  $origin=$imported?'USER_IMPORTED':'USER_SUPPLIED_DATA';
  revocationCheck($source['result']['source']===$origin,'origin');
  revocationCheck(isset($source['result']['detail']['content_context'])===$daily,'mode');
  $history=static fn()=>Store::page($db,$f->tenant,$u,$p,1,'decline_detection');
  $before=$history();
  revocationCheck(in_array($id,array_map('intval',array_column($before['items'],'id')),true),'owner history');
  $denied=static function(callable $read,string $label):void{
   try{$read();throw new LogicException('Unexpected access '.$label);}
   catch(RuntimeException $e){revocationCheck(in_array($e->getMessage(),['FORBIDDEN','LOCAL_REPORT_NOT_FOUND'],true),$label);}
  };
  foreach([[$f->other,$p],[$u,$f->projects[1]]] as [$other,$project]){
   $denied(fn()=>Store::get($db,$f->tenant,$other,$project,$id),'foreign report');
   revocationCheck(Store::page($db,$f->tenant,$other,$project,1,'decline_detection')['total']===0,'isolated history');
  }
  $where=$membership==='project_memberships'?'tenant_id=? AND user_id=? AND project_id=?':'tenant_id=? AND user_id=?';$args=[$f->tenant,$u];if($membership==='project_memberships')$args[]=$p;
  $db->prepare('UPDATE '.$membership.' SET revoked_at=UTC_TIMESTAMP() WHERE '.$where)->execute($args);
  $denied(fn()=>Store::get($db,$f->tenant,$u,$p,$id),'revoked report');
  $denied(fn()=>Pdf::render(Store::get($db,$f->tenant,$u,$p,$id),'en'),'revoked PDF');
  $denied($history,'revoked history');
  $denied(fn()=>Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,bin2hex(random_bytes(16))),'revoked write');
  try{JobSupervisor::run($db,$u,$p,$job['job_id'],8);throw new LogicException('REVOKED_REPORT_JOB_STARTED');}catch(RuntimeException $e){revocationCheck($e->getMessage()==='FORBIDDEN','revoked user must not start report job');}
  revocationCheck(Repo::read($db,$u,$p,$job['job_id'])===$job,'denial keeps VALIDATED state/revision');revocationCheck(Results::read($db,$u,$p,$job['job_id'])===null,'no result');revocationCheck(!$db->inTransaction(),'denial rolls back');
  $db->prepare('UPDATE '.$membership.' SET revoked_at=NULL WHERE '.$where)->execute($args);
  $run=JobSupervisor::run($db,$u,$p,$job['job_id'],8);revocationCheck($run['status']==='SUCCEEDED'&&$run['stop_confirmed'],'authorized restoration runs same job');revocationCheck(Results::read($db,$u,$p,$job['job_id'])['metrics']['alerts']===1,'literal result after restore');revocationCheck(Store::get($db,$f->tenant,$u,$p,$id)===$source,'source immutable');revocationCheck(($run['billing']['decision']??null)==='NO_BILLING_LINK','no billing');revocationCheck($history()['total']===$before['total'],'no extra reports');
  $profiles[]=['membership'=>$membership,'daily'=>$daily,'origin'=>$origin];
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'Unlinked report job revocation before claim,unchanged state/no child result,real CLI after restoring access;not running cancellation or linked finance acceptance']).PHP_EOL;
}finally{
 foreach(['project_memberships','tenant_memberships'] as $table)$db->prepare('UPDATE '.$table.' SET revoked_at=NULL WHERE tenant_id=? AND user_id=?')->execute([$f->tenant,$u]);
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$f->cleanup();
}
