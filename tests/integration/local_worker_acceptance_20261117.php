<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
require_once __DIR__.'/../../src/Services/OfflineJobBatchWorker.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{JobSupervisor,OfflineJobQueue as Queue,OfflineJobRunner,OfflineServiceGateway,OfflineJobResultStore as Results,MySqlOfflineJobRepository as Repo,OfflineJobCancellation as Cancel,OfflineJobBatchWorker as Batch,ProcessDeadline,OfflineWorkerLimits};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$mode=$argv[1]??'';
if(in_array($mode,['--fault','--gated','--supervise-gated'],true)){
 $db=AIVisiory\Infrastructure\Db::connect();$u=(int)$argv[2];$p=(int)$argv[3];$job=$argv[4];
 if($mode==='--supervise-gated'){
  $command=OfflineWorkerLimits::command(__FILE__,['--gated',(string)$u,(string)$p,$job,$argv[5],$argv[6]]);
  echo json_encode(JobSupervisor::runWithTrustedCommand($db,$u,$p,$job,6,$command,true)).PHP_EOL;exit;
 }
 echo 'AIVISIORY_CHILD_DB '.$db->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";flush();
 if($mode==='--fault'){
  $input=Queue::readInput($db,$u,$p,$job);$db->beginTransaction();$db->prepare('UPDATE service_runs SET issues=issues+1 WHERE id=? AND user_id=? AND project_id=?')->execute([$input['report_id'],$u,$p]);
  if($argv[5]==='crash')exit(37);if($argv[5]==='kill'){posix_kill(getmypid(),9);exit(38);}usleep(20000000);exit(39);
 }
 $lock=$argv[5];$marker=$argv[6];if(!preg_match('/^aiv-worker-[a-f0-9]{16}$/D',$lock)||!preg_match('~^/tmp/aiv-worker-[a-f0-9]{16}/ready\.json$~D',$marker))exit(40);
 file_put_contents($marker,json_encode(['job'=>$job,'ready'=>true]),LOCK_EX);chmod($marker,0600);
 $q=$db->prepare('SELECT GET_LOCK(?,3)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)exit(41);$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
 $result=OfflineJobRunner::runStored($db,new OfflineServiceGateway(dirname(__DIR__,2).'/config/services.json'),$u,$p,$job,Queue::readInput($db,$u,$p,$job));exit($result['status']==='SUCCEEDED'?0:42);
}
// The CI checkout and the disposable PHP HTTP server run under the same account.
if(PHP_OS_FAMILY==='Linux' && $mode===''){
 $root=dirname(__DIR__,2);
 $checks=[
  ['python3','-B',$root.'/scripts/check_runtime_source_permissions.py','--current-user'],
  [PHP_BINARY,__DIR__.'/cancel_acl_http_20261217.php'],
  [PHP_BINARY,__DIR__.'/running_job_access_stop_20261117.php'],
 ];
 foreach($checks as $command){
  $run=ProcessDeadline::run($command,60);
  $result=json_decode($run['stdout'],true);
  if(!$run['stop_confirmed']||$run['timed_out']||$run['exit_code']!==0||($result['status']??null)!=='PASS')
   throw new RuntimeException('WORKER_SECURITY_CHECK_FAILED '.basename($command[2]??$command[1]));
  fwrite(STDERR,basename($command[2]??$command[1]).' PASS '.($result['checked_sources']??$result['checks']).PHP_EOL);
 }
}
$f=new LargeDatasetFixture();$db=$f->db;$u=$f->user;$p=$f->projects[0];$n=0;$done=[];$errors=[];$lock=null;$dir=null;$oldPilot=getenv('AIVISIORY_PILOT_LIMITS');putenv('AIVISIORY_PILOT_LIMITS=YES');
function wk(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function wkFail(callable $fn,string $error):void{try{$fn();throw new LogicException('UNEXPECTED_WORKER_ACCEPT');}catch(DomainException $e){wk($e->getMessage()===$error,'expected '.$error.' got '.$e->getMessage());}}
function workerData(bool $content=false,bool $imported=false):array{
 $d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
 if($content)$d['content_context']=['page_url'=>'https://example.com/worker','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($imported)$d['_input_origin']='USER_IMPORTED';return $d;
}
$prepare=function(array $data,?int $project=null)use($db,$f,$u,$p):array{$project??=$p;$saved=Store::save($db,$f->tenant,$u,$project,'decline_detection',$data,bin2hex(random_bytes(16)));return [$saved['report_id'],JobBridge::prepare($db,$f->tenant,$u,$project,$saved['report_id'],$data)];};
try{
 //1. Real production supervisor and run_claimed_job child,not a RUNNING copy.
 foreach([false,true] as $content)foreach([false,true] as $imported){[$id,$job]=$prepare(workerData($content,$imported));$run=JobSupervisor::run($db,$u,$p,$job['job_id'],8);wk($run['status']==='SUCCEEDED'&&$run['stop_confirmed']&&$run['exit_code']===0,'actual CLI worker succeeds');$r=Results::read($db,$u,$p,$job['job_id']);wk($r['source']===($imported?'USER_IMPORTED':'USER_SUPPLIED_DATA')&&$r['metrics']['alerts']===1,'worker source/literal');wk(($run['billing']['decision']??null)==='NO_BILLING_LINK','unlinked worker never charges');$sourceReport=Store::get($db,$f->tenant,$u,$p,$id);$exportReport=$sourceReport;$exportReport['result']=$r;$pdf=\AIVisiory\ServiceWorkbench\Pdf::render($exportReport,$content?'ru':'en');wk(str_starts_with($pdf,'%PDF-')&&strlen($pdf)>1024,'actual worker result renders bounded PDF');wkFail(fn()=>JobSupervisor::run($db,$u,$p,$job['job_id'],8),'JOB_NOT_CLAIMABLE');wk(Results::read($db,$u,$p,$job['job_id'])===$r,'repeat cannot overwrite result');}
 $done[]='actual_cli_execution';
 //2. Maximum-shaped accepted content report must survive the worker result store too.
 $large=workerData(true,true);$large['history']=[];$date=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$v=9007199254740991;
 for($i=0;$i<365;$i++){$large['history'][]=['date'=>$date->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$v];$v=$v>0?floor($v/2):9007199254740991;}
 $large['content_context']['page_url']='https://example.com/'.str_repeat('a',2028);[$id,$job]=$prepare($large);$source=Store::get($db,$f->tenant,$u,$p,$id);$bytes=strlen(json_encode($source['result'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));wk($bytes>1048576&&$bytes<=6291456,'large accepted report actually exceeds1MiB');
 $run=JobSupervisor::run($db,$u,$p,$job['job_id'],15);wk($run['status']==='SUCCEEDED'&&$run['stop_confirmed'],'large worker result succeeds');$r=Results::read($db,$u,$p,$job['job_id']);wk($r['metrics']['alerts']===358&&count($r['recommendations'])===358,'large result retained without truncation');wk(Store::get($db,$f->tenant,$u,$p,$id)===$source,'worker preserves source report');
 // Default/provider/unknown metadata must not borrow the native report allowance.
 foreach(['ordinary_job','other_service','provider_metadata','unknown_method','unknown_source','absolute_overflow'] as $variant){
  if(in_array($variant,['ordinary_job','other_service'],true)){
   // Report-prefixed fixtures must have a real owned source after the claim ACL fix.
   // The deliberately different job service still must not borrow the native cap.
   if($variant==='other_service'){$source=Store::save($db,$f->tenant,$u,$p,'decline_detection',workerData(),bin2hex(random_bytes(16)));$testJob='report-'.$source['report_id'];}else $testJob='ordinary-'.bin2hex(random_bytes(8));
   Repo::create($db,$u,$p,\AIVisiory\Services\OfflineJobLifecycle::create($testJob,$variant==='other_service'?'keyword_research':'decline_detection'));Queue::enqueue($db,$u,$p,$testJob,[]);
  }else{[$testId,$testRecord]=$prepare(workerData(true,true));$testJob=$testRecord['job_id'];}
  Queue::claim($db,$u,$p,$testJob);$tooBig=$r;
  if($variant==='provider_metadata')$tooBig['detail']['provider_execution']=[];
  if($variant==='unknown_method')$tooBig['version']='unknown';if($variant==='unknown_source')$tooBig['source']='USER_IMPORTED_AI_OBSERVATIONS';
  if($variant==='absolute_overflow')$tooBig['padding']=str_repeat('x',6291457);
  try{Results::complete($db,$u,$p,$testJob,2,$tooBig);throw new LogicException('RESULT_BUDGET_BYPASS');}catch(LengthException $e){wk($e->getMessage()==='JOB_RESULT_TOO_LARGE','retained cap '.$variant);}
  $rows=$db->prepare('SELECT COUNT(*) FROM offline_analysis_job_results WHERE user_id=? AND project_id=? AND job_id=?');$rows->execute([$u,$p,$testJob]);wk((int)$rows->fetchColumn()===0,'rejected result not hidden by RUNNING status');wk(! $db->inTransaction()&&Repo::read($db,$u,$p,$testJob)['status']==='RUNNING'&&Results::read($db,$u,$p,$testJob)===null,'budget failure atomic');Repo::advance($db,$u,$p,$testJob,2,'FAILED','TEST_BUDGET_REJECTED');unset($tooBig);
 }
 // Reader rejects a same-size forged method instead of accepting a widened envelope.
 $q=$db->prepare('SELECT result_json FROM offline_analysis_job_results WHERE user_id=? AND project_id=? AND job_id=?');$q->execute([$u,$p,$job['job_id']]);$originalJson=$q->fetchColumn();$tampered=$r;$tampered['version']='unknown';
 try{$db->prepare('UPDATE offline_analysis_job_results SET result_json=? WHERE user_id=? AND project_id=? AND job_id=?')->execute([json_encode($tampered,JSON_THROW_ON_ERROR),$u,$p,$job['job_id']]);wkFail(fn()=>Results::read($db,$u,$p,$job['job_id']),'JOB_RESULT_INTEGRITY_ERROR');}
 finally{$db->prepare('UPDATE offline_analysis_job_results SET result_json=? WHERE user_id=? AND project_id=? AND job_id=?')->execute([$originalJson,$u,$p,$job['job_id']]);}wk(Results::read($db,$u,$p,$job['job_id'])===$r,'read guard preserves valid report');
$done[]='large_result_storage';
 //3. Safe cancellation before dispatch;terminal jobs never run again.
 [$id,$job]=$prepare(workerData());$a=Cancel::cancel($db,$u,$p,$job['job_id']);$b=Cancel::cancel($db,$u,$p,$job['job_id']);wk($a['job']['status']==='REJECTED'&&$b['job']===$a['job'],'cancel is terminal/idempotent');wk(($a['billing']['decision']??null)==='NO_BILLING_LINK','cancel no financial side effects');wkFail(fn()=>JobSupervisor::run($db,$u,$p,$job['job_id'],8),'JOB_NOT_CLAIMABLE');wk(Results::read($db,$u,$p,$job['job_id'])===null,'cancelled job has no result');$done[]='predispatch_cancellation';
 //4. Hold only an own child with a private named lock;cancel RUNNING must be denied.
 [$id,$job]=$prepare(workerData(true,true));$tag=bin2hex(random_bytes(8));$lock='aiv-worker-'.$tag;$dir='/tmp/'.$lock;mkdir($dir,0700);$marker=$dir.'/ready.json';$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);wk((int)$q->fetchColumn()===1,'own gate lock acquired');$handled=false;$cancelError=null;
 $command=OfflineWorkerLimits::command(__FILE__,['--supervise-gated',(string)$u,(string)$p,$job['job_id'],$lock,$marker]);
 $process=ProcessDeadline::run($command,12,'',static function(string $out)use($db,$u,$p,$job,$lock,$marker,&$handled,&$cancelError):bool{
  if(!$handled&&is_file($marker)){$handled=true;try{Cancel::cancel($db,$u,$p,$job['job_id']);$cancelError='ACCEPTED';}catch(Throwable $e){$cancelError=$e->getMessage();}finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}}return true;
 });
 wk($handled&&$cancelError==='JOB_NOT_CANCELLABLE','RUNNING cancellation safely denied');wk($process['stop_confirmed']&&!$process['timed_out']&&$process['exit_code']===0,'supervised gate parent stopped');$out=json_decode(trim($process['stdout']),true,32,JSON_THROW_ON_ERROR);wk($out['status']==='SUCCEEDED'&&$out['stop_confirmed'],'completion wins after denied cancellation');wk(Results::read($db,$u,$p,$job['job_id'])['metrics']['alerts']===1,'one completed result');$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);$lock=null;unlink($marker);rmdir($dir);$dir=null;$done[]='running_cancel_completion_race';
 //5. Only own child crash/SIGKILL/deadline. No automatic retry of uncertain work.
 foreach(['crash','kill','timeout'] as $fault){[$id,$job]=$prepare(workerData(true,true));$source=Store::get($db,$f->tenant,$u,$p,$id);$issues=$db->prepare('SELECT issues FROM service_runs WHERE id=? AND user_id=?');$issues->execute([$id,$u]);$beforeIssues=(int)$issues->fetchColumn();$command=OfflineWorkerLimits::command(__FILE__,['--fault',(string)$u,(string)$p,$job['job_id'],$fault]);$run=JobSupervisor::runWithTrustedCommand($db,$u,$p,$job['job_id'],$fault==='timeout'?1:6,$command,true);wk($run['stop_confirmed']&&$run['status']==='FAILED','own failed child stop confirmed '.$fault);wk($run['timed_out']===($fault==='timeout'),'correct timeout classification');if($fault==='crash')wk($run['exit_code']===37,'actual child exit37');if($fault==='kill')wk(function_exists('posix_kill')&&$run['exit_code']===-1,'own child actually signalled');wk(Results::read($db,$u,$p,$job['job_id'])===null,'failed job no partial result');wk(Store::get($db,$f->tenant,$u,$p,$id)===$source,'source report unchanged');$db->beginTransaction();$issues=$db->prepare('SELECT issues FROM service_runs WHERE id=? AND user_id=? FOR UPDATE NOWAIT');$issues->execute([$id,$u]);wk((int)$issues->fetchColumn()===$beforeIssues,'own write rolled back and row lock released');$db->rollBack();wkFail(fn()=>JobSupervisor::run($db,$u,$p,$job['job_id'],8),'JOB_NOT_CLAIMABLE');[$nextId,$next]=$prepare(workerData(true,true));wk(JobSupervisor::run($db,$u,$p,$next['job_id'],8)['status']==='SUCCEEDED','explicit new request recovers '.$fault);}
 $done[]='crash_timeout_explicit_recovery';
 //6. Bounded drain is scoped anddoesnot re-run terminal jobs.
 [$aId,$a]=$prepare(workerData());[$bId,$b]=$prepare(workerData(true,true));[$otherId,$other]=$prepare(workerData(),$f->projects[1]);$gateway=new OfflineServiceGateway(dirname(__DIR__,2).'/config/services.json');
 $cli=ProcessDeadline::run(OfflineWorkerLimits::command(dirname(__DIR__,2).'/scripts/run_offline_queue.php',[(string)$u,(string)$p,'1']),10);wk($cli['stop_confirmed']&&!$cli['timed_out']&&$cli['exit_code']===0,'actual scoped queue CLI');$one=json_decode(trim($cli['stdout']),true,32,JSON_THROW_ON_ERROR);wk($one['scanned']===1&&$one['succeeded']===1,'drain limit1');wk(Repo::read($db,$u,$p,$b['job_id'])['status']==='VALIDATED','second job remains pending');wk(Repo::read($db,$u,$f->projects[1],$other['job_id'])['status']==='VALIDATED','other project not drained');wk(Batch::drain($db,$gateway,$u,$p,1)['succeeded']===1,'second bounded drain');wk(Batch::drain($db,$gateway,$u,$p,1)['scanned']===0,'empty drain no repeat');Cancel::cancel($db,$u,$f->projects[1],$other['job_id']);
 $q=$db->prepare('SELECT COUNT(*) FROM offline_job_billing_links WHERE user_id=?');$q->execute([$u]);wk((int)$q->fetchColumn()===0,'no billing links created');$q=$db->prepare('SELECT COUNT(*) FROM wallet_accounts WHERE user_id=?');$q->execute([$u]);wk((int)$q->fetchColumn()===0,'no wallet created');$done[]='bounded_scoped_drain';
}catch(Throwable $e){$errors[]=$e->getMessage();}
finally{
 if($lock!==null)try{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}catch(Throwable $e){$errors[]='OWN_LOCK_CLEANUP_FAILED';}
 if($dir!==null){if(is_file($dir.'/ready.json'))unlink($dir.'/ready.json');if(is_dir($dir))rmdir($dir);}
 if($db->inTransaction())$db->rollBack();foreach($f->projects as $project)foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$f->cleanup();$oldPilot===false?putenv('AIVISIORY_PILOT_LIMITS'):putenv('AIVISIORY_PILOT_LIMITS='.$oldPilot);
}
echo json_encode(['status'=>$errors?'FAIL':'PASS','checks'=>$n,'completed'=>$done,'errors'=>$errors,'scope'=>'Six local unlinked worker criteria,actual CLI processes and own child faults;not host/SLA/network partition/production/billing/provider acceptance','provider_calls'=>0,'customer_charges'=>0]).PHP_EOL;exit($errors?1:0);
