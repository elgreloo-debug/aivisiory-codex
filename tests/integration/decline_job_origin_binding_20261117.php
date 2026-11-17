<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
use AIVisiory\ServiceWorkbench\{Store,Executor,JobBridge};
use AIVisiory\Services\{OfflineJobQueue as Queue,OfflineJobLifecycle as Life};
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$n=0;$profiles=[];
function jobOrigin(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 foreach(['observations','content_daily'] as $branch)foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin){
  $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
  if($branch==='content_daily')$data['content_context']=['page_url'=>'https://example.com/job-origin','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
  if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;
  $id=Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$data,bin2hex(random_bytes(16)))['report_id'];
  $job=JobBridge::prepare($db,$f->tenant,$f->user,$p,$id,$data);jobOrigin($job['status']==='VALIDATED','prepared not dispatched');jobOrigin(JobBridge::prepare($db,$f->tenant,$f->user,$p,$id,$data)===$job,'replay same job');
  $input=Queue::readInput($db,$f->user,$p,$job['job_id']);jobOrigin($input['workbench_version']===Executor::version('decline_detection',$data),'correct branch version frozen');jobOrigin(($input['data']['_input_origin']??'USER_SUPPLIED_DATA')===$origin,'origin frozen');
  $result=JobBridge::execute(Life::advance($job,'RUNNING'),$input,$p);jobOrigin($result['source']===$origin&&$result['metrics']['alerts']===1,'trusted function preserves source and literal');jobOrigin($result['billing_status']==='NOT_BILLABLE','no client charge');
  $changed=$data;if($origin==='USER_IMPORTED')unset($changed['_input_origin']);else $changed['_input_origin']='USER_IMPORTED';
  try{JobBridge::prepare($db,$f->tenant,$f->user,$p,$id,$changed);throw new LogicException('CHANGED_ORIGIN_ACCEPTED');}catch(DomainException $e){jobOrigin($e->getMessage()==='REPORT_INPUT_MISMATCH','origin mismatch rejected');}
  $profiles[]=['branch'=>$branch,'origin'=>$origin];foreach(['offline_analysis_job_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'Own durable preparation/version/origin binding and trusted execute function with synthetic RUNNING copy;not dispatched worker/provider/financial acceptance','provider_calls'=>0,'customer_charges'=>0]).PHP_EOL;
}finally{foreach(['offline_analysis_job_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$f->cleanup();}
