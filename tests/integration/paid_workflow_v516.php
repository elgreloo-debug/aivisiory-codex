<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/OfflineJobRunner.php';require_once __DIR__.'/../../src/Services/JobSupervisor.php';
require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
require_once __DIR__.'/../../src/Finance/ConfirmedJobReservation.php';
require_once __DIR__.'/../../src/Finance/FixedJobQuoteRegistry.php';
require_once __DIR__.'/../../src/Finance/WalletRefund.php';
require_once __DIR__.'/../../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{OfflineJobRunner,OfflineServiceGateway,OfflineJobCancellation,MySqlOfflineJobRepository};
use AIVisiory\Finance\{ConfirmedJobReservation,FixedJobQuoteRegistry,QuoteConfirmation,OfflineJobPostRun,OfflineJobRecovery,OfflineJobSettlement,WalletRefund,WalletIntegrityAudit,OfflineJobStart};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$relative=getenv('AIVISIORY_PAID_WORKFLOW_OUT')?:'verification/v516';
if(!preg_match('~^verification/[A-Za-z0-9_/-]+$~D',$relative)||str_contains($relative,'..'))throw new RuntimeException('INVALID_PROOF_PATH');
$root=realpath(__DIR__.'/../..');$proof=$root.'/'.$relative;
for($parent=$proof;$parent!==$root&&$parent!==dirname($parent);$parent=dirname($parent))if(is_link($parent)||is_file($parent.'/receipt.json')||is_file($parent.'/ledger.json'))throw new RuntimeException('REFUSE_SEALED_OUTPUT');
foreach(['queue-load.json','paid-workflow.json'] as $file)if(file_exists($proof.'/'.$file))throw new RuntimeException('NEW_PROOF_REQUIRED');
if(!is_dir($proof))mkdir($proof,0775,true);
$batchSetting=getenv('AIVISIORY_PAID_WORKFLOW_BATCH');$batchLimit=filter_var($batchSetting===false||$batchSetting===''?50:$batchSetting,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);if($batchLimit===false)throw new RuntimeException('INVALID_TEST_BATCH');
$db=\AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));$tenant=$user=$project=$wallet=0;$checks=[];$pricing=tempnam(sys_get_temp_dir(),'DEMO-pricing-');
function expect516(string $name,callable $f):void{global $checks;if(!$f())throw new RuntimeException($name);$checks[]=$name;}
function reject516(string $name,callable $f):void{expect516($name,function()use($f){try{$f();}catch(DomainException|InvalidArgumentException|LengthException|RuntimeException $e){return true;}return false;});}
/** Two independent PHP/PDO connections released at the same instant. */
function race516(string $body):array {
 $processes=[];$barrier=microtime(true)+.4;
 for($i=0;$i<2;$i++){
  $proc=proc_open(['php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));if(!is_resource($proc))throw new RuntimeException('race process unavailable');
  $code='<?php require "src/Db.php";require "src/Finance/ConfirmedJobReservation.php";require "src/Finance/OfflineJobSettlement.php";require "src/Finance/WalletRefund.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();while(microtime(true)<'.var_export($barrier,true).')usleep(1000);'.$body;
  fwrite($pipes[0],$code);fclose($pipes[0]);$processes[]=[$proc,$pipes];
 }
 $results=[];foreach($processes as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException('race failed '.$err);$results[]=json_decode($out,true,32,JSON_THROW_ON_ERROR);}return $results;
}
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO paid workflow '.$tag]);$tenant=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['demo-paid-'.$tag.'@example.invalid']);$user=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenant,$user]);
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,'demo-'.$tag.'.example.invalid']);$project=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$user]);
 $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',5000)")->execute([$user]);$wallet=(int)$db->lastInsertId();
 // A durable DEMO credit with matching topup record, never a real payment.
 $db->prepare("INSERT INTO wallet_topups(wallet_id,provider_order_id,provider_capture_id,amount_cents,currency,state,idempotency_key) VALUES(?,?,?,5000,'USD','COMPLETED',?)")->execute([$wallet,'DEMO-order-'.$tag,'DEMO-capture-'.$tag,$tag]);$topup=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference) VALUES(?,?,'TOPUP',5000,0,?)")->execute([$wallet,'topup:'.$topup,'DEMO-capture-'.$tag]);
 file_put_contents($pricing,json_encode(['DEMO'=>true,'services'=>['keyword_research'=>['verified'=>true,'currency'=>'USD','billing_model'=>'FIXED_PRICE','client_price_cents'=>125]]]));
 // The worker has synthetic data. Only the dedicated test wallet may charge this result.
 require_once __DIR__.'/../../src/Finance/MockWorkflow.php';
 $registered=FixedJobQuoteRegistry::resolve('keyword_research',$pricing);
 $quote=\AIVisiory\Finance\MockWorkflow::quote('keyword_research');
 expect516('demo contract matches fixed quote',fn()=>$quote===($registered+['mock'=>true]));
 putenv('AIVISIORY_ENABLE_MOCK_WORKFLOW=YES');
 \AIVisiory\Finance\MockWorkflow::guard($db);
 $secret=random_bytes(32);$now=time();
 $data=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true)['inputs']['keyword_research']??null;
 if(!is_array($data))throw new RuntimeException('fixture missing');
 $prepare=function()use($db,$tenant,$user,$project,$data){$saved=Store::save($db,$tenant,$user,$project,'keyword_research',$data,bin2hex(random_bytes(16)));return [$saved['report_id'],JobBridge::prepare($db,$tenant,$user,$project,$saved['report_id'],$data)];};
 $reserve=function($job)use($db,$user,$project,$quote,$secret,$now){$token=QuoteConfirmation::issue($user,$project,$job,$quote,$now+600,$secret);return ConfirmedJobReservation::execute($db,$user,$project,$job,$quote,$token,$now,$secret);};
 $empty=Store::save($db,$tenant,$user,$project,'keyword_research',[],bin2hex(random_bytes(16)))['report_id'];reject516('empty report cannot become a billable job',fn()=>JobBridge::prepare($db,$tenant,$user,$project,$empty,[]));
 [$rid,$job]=$prepare();$id=$job['job_id'];
 expect516('report to validated durable job',fn()=>$job['status']==='VALIDATED'&&$id==='report-'.$rid);
 expect516('prepare replay same job',fn()=>JobBridge::prepare($db,$tenant,$user,$project,$rid,$data)===$job);
 reject516('changed input rejected',fn()=>JobBridge::prepare($db,$tenant,$user,$project,$rid,['rows'=>[]]));
 reject516('cross user report denied',fn()=>JobBridge::prepare($db,$tenant,$user+999999,$project,$rid,$data));
 $expired=QuoteConfirmation::issue($user,$project,$id,$quote,$now-1,$secret);
 reject516('expired confirmation no reserve',fn()=>ConfirmedJobReservation::execute($db,$user,$project,$id,$quote,$expired,$now,$secret));
 $boundary=QuoteConfirmation::issue($user,$project,$id,$quote,$now,$secret);reject516('expiry exact boundary rejected',fn()=>ConfirmedJobReservation::execute($db,$user,$project,$id,$quote,$boundary,$now,$secret));
 $token=QuoteConfirmation::issue($user,$project,$id,$quote,$now+600,$secret);
 $race=race516('echo json_encode(\\AIVisiory\\Finance\\ConfirmedJobReservation::execute($db,'.implode(',',array_map(fn($v)=>var_export($v,true),[$user,$project,$id,$quote,$token,$now,$secret])).'));');
 expect516('concurrent confirmation reserves exactly once',fn()=>count(array_filter($race,fn($r)=>!$r['replayed']))===1&&$race[0]['operation_id']===$race[1]['operation_id']);
 $op=$race[0];expect516('reserve replay',fn()=>$reserve($id)['replayed']);
 $gateway=new OfflineServiceGateway(__DIR__.'/../../config/services.json');
 $run=OfflineJobRunner::runQueued($db,$gateway,$user,$project,$id);expect516('worker executes workbench input',fn()=>$run['status']==='SUCCEEDED');
 reject516('duplicate claim denied',fn()=>OfflineJobRunner::runQueued($db,$gateway,$user,$project,$id));
 $race=race516('echo json_encode(\\AIVisiory\\Finance\\OfflineJobSettlement::settle($db,'.implode(',',array_map(fn($v)=>var_export($v,true),[$user,$project,$id])).'));');
 expect516('concurrent settlement charges exactly once',fn()=>count(array_filter($race,fn($r)=>!$r['replayed']))===1);
 $settled=OfflineJobPostRun::afterRun($db,$user,$project,$id,'SUCCEEDED');expect516('verified completion charges mock cents',fn()=>$race[0]['charged_cents']===125&&$settled['result']['state']==='CHARGED');
 expect516('settle replay no duplicate charge',fn()=>OfflineJobSettlement::settle($db,$user,$project,$id)['replayed']);
 expect516('confirm replay after charge',fn()=>$reserve($id)['state']==='CHARGED');
 $refundRace=race516('echo json_encode(\\AIVisiory\\Finance\\WalletRefund::credit($db,'.implode(',',array_map(fn($v)=>var_export($v,true),[$user,$op['operation_id'],50,'demo-refund-key-001'])).'));');expect516('concurrent refund credits exactly once',fn()=>count(array_filter($refundRace,fn($r)=>!$r['replayed']))===1);
 expect516('refund replay',fn()=>WalletRefund::credit($db,$user,$op['operation_id'],50,'demo-refund-key-001')['replayed']);
 reject516('refund changed replay rejected',fn()=>WalletRefund::credit($db,$user,$op['operation_id'],51,'demo-refund-key-001'));
 reject516('refund above remaining charge rejected',fn()=>WalletRefund::credit($db,$user,$op['operation_id'],76,'demo-refund-key-002'));
 WalletRefund::credit($db,$user,$op['operation_id'],75,'demo-refund-key-002');
 [$rid,$job]=$prepare();$reserve($job['job_id']);$cancel=OfflineJobCancellation::cancel($db,$user,$project,$job['job_id']);expect516('cancel releases reserve',fn()=>$cancel['billing']['result']['state']==='CANCELLED');
 expect516('cancel replay',fn()=>OfflineJobCancellation::cancel($db,$user,$project,$job['job_id'])['job']['status']==='REJECTED');
 [$rid,$job]=$prepare();$reserve($job['job_id']);OfflineJobStart::claim($db,$user,$project,$job['job_id']);
 reject516('uncertain running job cannot cancel',fn()=>OfflineJobCancellation::cancel($db,$user,$project,$job['job_id']));
 expect516('worker crash keeps reserve pending review',fn()=>OfflineJobRecovery::reconcile($db,$user,$project,$job['job_id'])['decision']==='MANUAL_REVIEW');
 // Worker definitively ended: simulated deadline/failure, then recover after a crash before release.
 MySqlOfflineJobRepository::advance($db,$user,$project,$job['job_id'],2,'FAILED','EXECUTION_TIMEOUT');
 expect516('definite timeout releases reserve',fn()=>OfflineJobRecovery::reconcile($db,$user,$project,$job['job_id'])['state']==='CANCELLED');

 [$rid,$job]=$prepare();$reserve($job['job_id']);$began=microtime(true);
 $super=\AIVisiory\Services\JobSupervisor::runWithTrustedCommand($db,$user,$project,$job['job_id'],1,[PHP_BINARY,'-r','while(true)usleep(100000);']);
 expect516('real timeout confirms child stop before reserve release',fn()=>$super['stop_confirmed']&&$super['timed_out']&&$super['status']==='FAILED'&&$super['billing']['result']['state']==='CANCELLED'&&microtime(true)-$began<6);
 [$rid,$job]=$prepare();$reserve($job['job_id']);$super=\AIVisiory\Services\JobSupervisor::runWithTrustedCommand($db,$user,$project,$job['job_id'],2,[PHP_BINARY,'-r','exit(7);']);
 expect516('actual worker crash releases confirmed stopped job',fn()=>$super['status']==='FAILED'&&$super['stop_confirmed']&&$super['exit_code']===7);
 if(getenv('AIVISIORY_PILOT_LIMITS')==='YES'){
  [$rid,$job]=$prepare();$reserve($job['job_id']);$command=\AIVisiory\Services\OfflineWorkerLimits::command(__DIR__.'/../fixtures/worker_limits_probe_20261113.php',['allocate']);
  $super=\AIVisiory\Services\JobSupervisor::runWithTrustedCommand($db,$user,$project,$job['job_id'],5,$command);
  expect516('real PHP heap failure releases reserve only after confirmed exit',fn()=>$super['status']==='FAILED'&&$super['stop_confirmed']&&!$super['timed_out']&&$super['billing']['result']['state']==='CANCELLED');
 }

 [$rid,$job]=$prepare();$normal=$reserve($job['job_id']);$super=\AIVisiory\Services\JobSupervisor::run($db,$user,$project,$job['job_id'],10);
 expect516('supervised real workbench commits and settles',fn()=>$super['status']==='SUCCEEDED'&&$super['billing']['result']['state']==='CHARGED');
 WalletRefund::credit($db,$user,$normal['operation_id'],125,'demo-supervised-refund-01');

 [$rid,$job]=$prepare();$late=$reserve($job['job_id']);
 $scope=implode(',',array_map(fn($v)=>var_export($v,true),[$user,$project,$job['job_id']]));
 $code='require "src/Db.php";require "src/Services/OfflineJobRunner.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();$g=new \\AIVisiory\\Services\\OfflineServiceGateway("config/services.json");$in=\\AIVisiory\\Services\\OfflineJobQueue::readInput($db,'.$scope.');\\AIVisiory\\Services\\OfflineJobRunner::runStored($db,$g,'.$scope.',$in);while(true)usleep(100000);';
 $super=\AIVisiory\Services\JobSupervisor::runWithTrustedCommand($db,$user,$project,$job['job_id'],1,[PHP_BINARY,'-r',$code]);
 expect516('committed success wins deadline race',fn()=>$super['timed_out']&&$super['stop_confirmed']&&$super['status']==='SUCCEEDED'&&$super['billing']['result']['state']==='CHARGED');
 WalletRefund::credit($db,$user,$late['operation_id'],125,'demo-late-success-refund');
 $largeUrl='https://demo-'.$tag.'.example.invalid/large';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$largeUrl,hash('sha256',$largeUrl,true)]);$largeUrlId=(int)$db->lastInsertId();
 $large=['html'=>'<html lang="en"><head><title>Large fixture</title></head><body><h1>Large</h1><p>'.str_repeat('bounded ',25000).'</p></body></html>'];
 $largeReport=Store::save($db,$tenant,$user,$project,'page_seo',$large,bin2hex(random_bytes(16)),'en',$largeUrlId)['report_id'];$largeJob=JobBridge::prepare($db,$tenant,$user,$project,$largeReport,$large);
 $super=\AIVisiory\Services\JobSupervisor::run($db,$user,$project,$largeJob['job_id'],15);
 expect516('200 KiB supplied HTML persists and executes through large store',fn()=>$super['status']==='SUCCEEDED');
 $oversize=['blob'=>str_repeat('x',\AIVisiory\Services\OfflineJobQueue::MAX_INPUT_BYTES+1)];reject516('above 2 MiB remains bounded',fn()=>\AIVisiory\Services\OfflineJobQueue::encodeInput($oversize));
 if(getenv('AIVISIORY_PAID_WORKFLOW_DB_LOSS')==='YES')foreach(['parent','child'] as $lostSide){
  [$rid,$lostJob]=$prepare();$lostReservation=$reserve($lostJob['job_id']);$beforeLoss=WalletIntegrityAudit::inspect($db,$wallet);$reservedQuery=$db->prepare('SELECT reserved_cents FROM wallet_accounts WHERE id=?');$reservedQuery->execute([$wallet]);$beforeReserved=(int)$reservedQuery->fetchColumn();
  $lostParent=\AIVisiory\Infrastructure\Db::connect();$lostConnection=(int)$lostParent->query('SELECT CONNECTION_ID()')->fetchColumn();
  $killCode='require "src/Db.php";$db=AIVisiory\\Infrastructure\\Db::connect();$db->exec("KILL CONNECTION '.$lostConnection.'");while(true)usleep(10000);';
  if($lostSide==='child')$killCode='require "src/Db.php";$own=AIVisiory\\Infrastructure\\Db::connect();$id=(int)$own->query("SELECT CONNECTION_ID()")->fetchColumn();echo "AIVISIORY_CHILD_DB ".$id."\\n";flush();$killer=AIVisiory\\Infrastructure\\Db::connect();$killer->exec("KILL CONNECTION ".$id);while(true)usleep(10000);';
  $lostResult=\AIVisiory\Services\JobSupervisor::runWithTrustedCommand($lostParent,$user,$project,$lostJob['job_id'],15,[PHP_BINARY,'-r',$killCode],$lostSide==='child');
  expect516('DB loss confirms child stop but requires review',fn()=>$lostResult['stop_confirmed']&&$lostResult['status']==='RUNNING'&&$lostResult['reason']==='DEPENDENCY_UNAVAILABLE'&&($lostSide!=='child'||$lostResult['child_connection_reported']));
  $afterLoss=WalletIntegrityAudit::inspect($db,$wallet);$reservedQuery->execute([$wallet]);$afterReserved=(int)$reservedQuery->fetchColumn();
  expect516('DB loss neither charges nor releases held fixture reserve',fn()=>$afterLoss['available_cents']===$beforeLoss['available_cents']&&$afterReserved===$beforeReserved&&$afterReserved===125&&$afterLoss['ok']);
  $q=$db->prepare('SELECT state FROM billable_operations WHERE id=?');$q->execute([$lostReservation['operation_id']]);
  expect516('DB loss leaves operation running for reconciliation',fn()=>$q->fetchColumn()==='RUNNING');
  expect516('uncertain durable job remains review-only',fn()=>OfflineJobRecovery::reconcile($db,$user,$project,$lostJob['job_id'])['decision']==='MANUAL_REVIEW');
  MySqlOfflineJobRepository::advance($db,$user,$project,$lostJob['job_id'],2,'FAILED','TEST_CONFIRMED_CHILD_STOP');
  expect516('explicit confirmed-stop reconciliation releases fixture reserve',fn()=>OfflineJobRecovery::reconcile($db,$user,$project,$lostJob['job_id'])['state']==='CANCELLED');
 }
 $audit=WalletIntegrityAudit::inspect($db,$wallet);expect516('ledger integrity after charge refund cancel timeout',fn()=>$audit['ok']);
 expect516('final DEMO balance unchanged',fn()=>$audit['available_cents']===5000);
 require_once __DIR__.'/../../src/Services/OfflineJobBatchWorker.php';require_once __DIR__.'/../../src/Services/QueueHealth.php';
 if(getenv('AIVISIORY_PILOT_LIMITS')==='YES'){
  [$rid,$first]=$prepare();$reserve($first['job_id']);OfflineJobStart::claim($db,$user,$project,$first['job_id']);
  [$rid,$second]=$prepare();$reserve($second['job_id']);[$rid,$third]=$prepare();$beforeJobs=(int)$db->query('SELECT COUNT(*) FROM offline_analysis_jobs WHERE project_id='.$project)->fetchColumn();
  expect516('report bridge cannot bypass project pending cap',function()use($prepare){try{$prepare();}catch(RuntimeException $e){return $e->getMessage()==='PROJECT_QUEUE_LIMIT';}return false;});
  expect516('rejected report bridge creates no job',fn()=>(int)$db->query('SELECT COUNT(*) FROM offline_analysis_jobs WHERE project_id='.$project)->fetchColumn()===$beforeJobs);
  expect516('financial start cannot bypass active cap',function()use($db,$user,$project,$second){try{OfflineJobStart::claim($db,$user,$project,$second['job_id']);}catch(RuntimeException $e){return $e->getMessage()==='PROJECT_ACTIVE_LIMIT';}return false;});
  expect516('blocked financial start preserves validated job',fn()=>MySqlOfflineJobRepository::read($db,$user,$project,$second['job_id'])['status']==='VALIDATED');
  $blocked=\AIVisiory\Services\OfflineJobBatchWorker::drain($db,$gateway,$user,$project,2);expect516('capacity skip is not failed job or reconciliation',fn()=>$blocked['skipped_concurrent']===2&&$blocked['failed_or_unresolved']===0&&count(array_filter($blocked['jobs'],fn($row)=>$row['status']==='SKIPPED_PROJECT_LIMIT'))===2);
  MySqlOfflineJobRepository::advance($db,$user,$project,$first['job_id'],2,'FAILED','TEST_STOP_CONFIRMED');OfflineJobRecovery::reconcile($db,$user,$project,$first['job_id']);
  OfflineJobStart::claim($db,$user,$project,$second['job_id']);MySqlOfflineJobRepository::advance($db,$user,$project,$second['job_id'],2,'FAILED','TEST_STOP_CONFIRMED');OfflineJobRecovery::reconcile($db,$user,$project,$second['job_id']);OfflineJobCancellation::cancel($db,$user,$project,$third['job_id']);
  expect516('all pilot-cap test funds released',fn()=>WalletIntegrityAudit::inspect($db,$wallet)['available_cents']===5000);
 }

 for($i=0;$i<$batchLimit;$i++)$prepare();$start=microtime(true);
 $batch=\AIVisiory\Services\OfflineJobBatchWorker::drain($db,$gateway,$user,$project,$batchLimit);$seconds=microtime(true)-$start;
 expect516('bounded queue drains selected local jobs',fn()=>$batch['scanned']===$batchLimit&&$batch['succeeded']===$batchLimit&&$batch['failed_or_unresolved']===0);
 expect516('second queue drain executes nothing',fn()=>\AIVisiory\Services\OfflineJobBatchWorker::drain($db,$gateway,$user,$project,$batchLimit)['scanned']===0);
 $health=\AIVisiory\Services\QueueHealth::inspect($db);expect516('queue health counters readable',fn()=>isset($health['queue_counts']['SUCCEEDED']));
 file_put_contents($proof.'/queue-load.json',json_encode(['scope'=>'Bounded selected single-worker local drain, NOT production load certification','jobs'=>$batchLimit,'seconds'=>$seconds,'jobs_per_second'=>$batchLimit/max(.001,$seconds),'replay_scanned'=>0,'health'=>$health],JSON_PRETTY_PRINT));
 file_put_contents($proof.'/paid-workflow.json',json_encode(['scope'=>'DEMO local MySQL; no provider calls, no production prices','checks'=>$checks,'audit'=>$audit],JSON_PRETTY_PRINT));echo 'PASS '.count($checks)." paid workflow assertions\n";
}finally{
 if($wallet){$db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$user]);$db->prepare('DELETE FROM wallet_ledger WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_topups WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);}
 if($project){foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);unlink($pricing);
}
