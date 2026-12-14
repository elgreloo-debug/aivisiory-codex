<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{JobSupervisor,OfflineJobResultStore};
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$c=['page_url'=>'https://example.com/a','metric'=>'clicks','unit'=>'count','timezone'=>'Pacific/Apia','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
try{
 foreach(['en','ru','uk','ua'] as $lang){
  $d=['history'=>[['date'=>'2011-12-29','value'=>100],['date'=>'2011-12-30','value'=>50]],'content_context'=>$c];$key=bin2hex(random_bytes(16));
  $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$f->tenant]);$before=(int)$q->fetchColumn();
  try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang);throw new LogicException('INVALID_DAY_SAVED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_HISTORY')throw $e;$n++;}
  $q->execute([$f->tenant]);if((int)$q->fetchColumn()!==$before||$db->inTransaction())throw new RuntimeException('ROLLBACK_FAILED');$n++;
  $d['content_context']['timezone']='Europe/Kyiv';$d['history'][0]['date']='2026-03-28';$d['history'][1]['date']='2026-03-29';$saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang);$r=Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id']);
  if(($saved['replayed']??false)||$r['result']['detail']['alerts'][0]['comparison_days']!==1||$r['result']['detail']['content_context']['timezone']!=='Europe/Kyiv')throw new RuntimeException('DST_ROUNDTRIP_FAILED');$n++;
  if(!Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang)['replayed'])throw new RuntimeException('REPLAY_FAILED');$n++;
 }
 // Kyiv's 23- and 25-hour local days both count as one calendar day.
 foreach([['2026-03-29','2026-03-30'],['2026-10-25','2026-10-26']] as [$from,$to]){
  $project=$f->projects[0];
  $input=['history'=>[['date'=>$from,'value'=>100],['date'=>$to,'value'=>80]],
   'content_context'=>array_replace($c,['timezone'=>'Europe/Kyiv']),'_input_origin'=>'USER_IMPORTED'];
  $saved=Store::save($db,$f->tenant,$f->user,$project,'decline_detection',$input,bin2hex(random_bytes(16)),'en');
  $job=JobBridge::prepare($db,$f->tenant,$f->user,$project,$saved['report_id'],$input,'en');
  $run=JobSupervisor::run($db,$f->user,$project,$job['job_id'],8);
  if($run['status']!=='SUCCEEDED'||!$run['stop_confirmed']||($run['billing']['decision']??null)!=='NO_BILLING_LINK')throw new RuntimeException('DST_WORKER_FAILED');
  $n++;
  $result=OfflineJobResultStore::read($db,$f->user,$project,$job['job_id']);
  $alert=$result['detail']['alerts'][0]??[];
  if($result['metrics']['alerts']!==1||$alert['comparison_days']!==1||$alert['change_percent']!=-20||$alert['date']!==$to||$result['source']!=='USER_IMPORTED')throw new RuntimeException('DST_WORKER_RESULT_MISMATCH');
  $n++;
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own disposable fixtures only;reject/rollback,no poisoned key,DST roundtrip, replay and real unlinked CLI worker']).PHP_EOL;
}finally{
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table){
  $db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$f->projects[0],$f->user]);
 }
 $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
 $f->cleanup();
}
