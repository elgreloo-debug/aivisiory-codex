<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../../src/ServiceWorkbench/DeclinePdfSections.php';
require_once __DIR__.'/../../src/ServiceWorkbench/PdfBudget.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\ServiceWorkbench\{Store,Executor,ServiceInputProtocol,JobBridge,SavedMetricComparison,ReportBudget,PdfBudget,DeclinePdfSections};
use AIVisiory\Services\{JobSupervisor,OfflineJobResultStore as Results};
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$n=0;$server=null;$sid=null;$log=tempnam(sys_get_temp_dir(),'method-transition-');
$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);$n++;};
try{
 session_start(\AIVisiory\Security\Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0');if(!$socket)throw new RuntimeException('PORT_FAILED');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_FAILED');
 $ready=false;for($i=0;$i<60;$i++){$socket=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($socket){fclose($socket);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 $post=static function(int $report,array $data)use($p,$address,$sid,$csrf):array{
  $body=['action'=>'from_report','project_id'=>$p,'report_id'=>$report,'data'=>$data,'lang'=>'en','csrf'=>$csrf];
  $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>json_encode($body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/offline-jobs',false,$context);if(!is_string($raw))throw new RuntimeException('HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$match);return [(int)$match[1],json_decode($raw,true,64,JSON_THROW_ON_ERROR)];
 };
 foreach([false,true] as $content){
  $legacyMethod=$content?'decline-content-daily-20261115':'decline-strict-input-20261113';
  $data=['history'=>[['date'=>'2026-01-01','value'=>9007199254740000],['date'=>'2026-01-02','value'=>7205309043829264]],'_source_context'=>['property'=>'example.com','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false]];
  if($content)$data['content_context']=['page_url'=>'https://example.com/method','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
  $legacyKey=bin2hex(random_bytes(16));$id=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,$legacyKey)['report_id'];
  // Only this fixture row is converted to a consistent historical method/hash snapshot.
  $legacy=Store::get($db,$f->tenant,$u,$p,$id)['result'];$legacy['version']=$legacyMethod;$legacy['detail']['alerts'][0]['change_percent']=-20.01;
  foreach($legacy['checks'] as &$c)if(isset($c['evidence']['change_percent']))$c['evidence']['change_percent']=-20.01;unset($c);
  foreach($legacy['recommendations'] as &$r){$r['analysis_version']=$legacyMethod;$r['evidence']['observations']['change_percent']=-20.01;$r['problem']=str_replace('(-20%)','(-20.01%)',$r['problem']);}unset($r);
  $normalized=ServiceInputProtocol::normalize('decline_detection',$data);$hash=hash('sha256',json_encode(['decline_detection',null,null,$normalized,'en',$legacyMethod],JSON_THROW_ON_ERROR),true);
  $db->prepare('UPDATE service_runs SET analyzer_version=?,input_sha256=?,report_json=? WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?')->execute([$legacyMethod,$hash,json_encode($legacy,JSON_THROW_ON_ERROR),$id,$f->tenant,$p,$u]);
  $before=Store::get($db,$f->tenant,$u,$p,$id);
  try{JobBridge::prepare($db,$f->tenant,$u,$p,$id,$data);throw new LogicException('LEGACY_METHOD_JOB_ACCEPTED');}catch(DomainException $e){$check($e->getMessage()==='REPORT_METHOD_CHANGED','legacy job rejects before execution');}
  [$httpStatus,$httpReply]=$post($id,$data);$check($httpStatus===409&&($httpReply['error']??null)==='REPORT_METHOD_CHANGED'&&!isset($httpReply['job']),'authenticated HTTP rejects legacy method without a job');
  $q=$db->prepare('SELECT COUNT(*) FROM offline_analysis_jobs WHERE user_id=? AND project_id=?');$q->execute([$u,$p]);$check((int)$q->fetchColumn()===0&&!$db->inTransaction(),'no job or transaction after method denial');
  $check(Store::get($db,$f->tenant,$u,$p,$id)===$before,'legacy source remains immutable');
  try{Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,$legacyKey);throw new LogicException('LEGACY_KEY_REUSED');}catch(DomainException $e){$check($e->getMessage()==='IDEMPOTENCY_CONFLICT','same legacy key cannot silently recompute');}
  // A job queued before the upgrade must remain VALIDATED; no child or failed-state rewrite.
  $oldJob=\AIVisiory\Services\OfflineJobLifecycle::advance(\AIVisiory\Services\OfflineJobLifecycle::create('report-'.$id,'decline_detection'),'VALIDATED');
  $oldInput=\AIVisiory\Services\OfflineJobQueue::encodeInput(['workbench_version'=>$legacyMethod,'report_id'=>$id,'data'=>$data,'lang'=>'en','context'=>[]]);
  $db->beginTransaction();$db->prepare('INSERT INTO offline_analysis_jobs(user_id,project_id,job_id,service_id,status,revision,snapshot_json) VALUES(?,?,?,?,?,?,?)')->execute([$u,$p,$oldJob['job_id'],'decline_detection','VALIDATED',1,\AIVisiory\Services\OfflineJobLifecycle::encodeSnapshot($oldJob)]);
  \AIVisiory\Services\OfflineJobQueue::persistInput($db,$u,$p,$oldJob['job_id'],$oldInput);$db->commit();$oldRead=\AIVisiory\Services\OfflineJobQueue::readInput($db,$u,$p,$oldJob['job_id']);
  try{JobSupervisor::run($db,$u,$p,$oldJob['job_id'],8);throw new LogicException('LEGACY_QUEUED_JOB_CLAIMED');}catch(DomainException $e){$check($e->getMessage()==='REPORT_METHOD_CHANGED','queued legacy method rejected before claim');}
  $check(\AIVisiory\Services\MySqlOfflineJobRepository::read($db,$u,$p,$oldJob['job_id'])===$oldJob&&!$db->inTransaction(),'queued legacy state and revision unchanged');
  $check(Results::read($db,$u,$p,$oldJob['job_id'])===null&&Store::get($db,$f->tenant,$u,$p,$id)===$before,'queued legacy has no child result or source rewrite');
  $check(\AIVisiory\Services\OfflineJobQueue::readInput($db,$u,$p,$oldJob['job_id'])===$oldRead,'queued legacy durable input unchanged');
  $freshId=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,bin2hex(random_bytes(16)))['report_id'];$fresh=Store::get($db,$f->tenant,$u,$p,$freshId);
  $check($fresh['result']['version']!==$legacyMethod,'new numerical method explicitly labelled');$check((float)$fresh['result']['detail']['alerts'][0]['change_percent']===-20.0,'new result oracle');
  $comparison=SavedMetricComparison::get($db,$f->tenant,$u,$p,$id,$freshId);$check($comparison['status']==='INCOMPARABLE'&&$comparison['reason']==='IDENTITY_MISMATCH'&&in_array('version',$comparison['mismatched_fields'],true)&&$comparison['groups']===[],'legacy/current comparison exposes method mismatch');
  $same=SavedMetricComparison::get($db,$f->tenant,$u,$p,$id,$id);$check($same['status']==='COMPARABLE','historical self comparison retained');
  if($content)foreach([$before['result'],$fresh['result']] as $report){unset($report['detail']['content_context']);$bad=\AIVisiory\ServiceWorkbench\ReportComparison::compare($report,$report);$check($bad['reason']==='INVALID_SOURCE_CONTEXT','both content methods still require saved context');}
  $provider=$fresh['result'];$provider['detail']['provider_execution']=[];$check(ReportBudget::limit('decline_detection',$provider,true)===524288&&PdfBudget::limit($provider)===5000,'new methods do not broaden provider budgets');
  foreach([$before['result'],$fresh['result']] as $report){$check(ReportBudget::limit('decline_detection',$report)===($content?6291456:2097152),'legacy/current storage budget retained');$check(PdfBudget::limit($report)===25000&&DeclinePdfSections::supports($report),'legacy/current full PDF path retained');if($content)$check(!str_contains(implode("\n",DeclinePdfSections::lines($report,'en')),'https://example.com/method'),'legacy/current sections deduplicate content context');}
  $job=JobBridge::prepare($db,$f->tenant,$u,$p,$freshId,$data);[$httpStatus,$httpReply]=$post($freshId,$data);$check($httpStatus===200&&($httpReply['job']['job_id']??null)===$job['job_id']&&($httpReply['charged_cents']??null)===0,'same-session HTTP prepares current method without charge');$wrong=$data;$wrong['history'][1]['value']=1;[$conflictStatus,$conflictReply]=$post($freshId,$wrong);$check($conflictStatus===409&&($conflictReply['error']??null)==='JOB_CONFLICT','unrelated input conflict keeps generic safe code');$run=JobSupervisor::run($db,$u,$p,$job['job_id'],8);$result=Results::read($db,$u,$p,$job['job_id']);
  $check($run['status']==='SUCCEEDED'&&$run['stop_confirmed']&&$result['version']===$fresh['result']['version']&&(float)$result['detail']['alerts'][0]['change_percent']===-20.0,'new-method child executes correctly');
  $check(Store::get($db,$f->tenant,$u,$p,$id)===$before&&Store::get($db,$f->tenant,$u,$p,$freshId)===$fresh,'old/new source reports unchanged');
  foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=?')->execute([$u,$p]);
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'real HTTP/MySQL historical method snapshot, job rejection, comparison boundary, legacy/current budget/PDF support and actual new-method child; no user history rewrites'])."\n";
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}if(is_file($log))unlink($log);if($sid){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;if(is_file($file))unlink($file);}
 if($db->inTransaction())$db->rollBack();
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$p,$u]);$f->cleanup();
}
