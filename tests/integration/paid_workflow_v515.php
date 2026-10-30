<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/OfflineJobRunner.php';
require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
require_once __DIR__.'/../../src/Finance/ConfirmedJobReservation.php';
require_once __DIR__.'/../../src/Finance/FixedJobQuoteRegistry.php';
require_once __DIR__.'/../../src/Finance/WalletRefund.php';
require_once __DIR__.'/../../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{OfflineJobRunner,OfflineServiceGateway,OfflineJobCancellation,MySqlOfflineJobRepository};
use AIVisiory\Finance\{ConfirmedJobReservation,FixedJobQuoteRegistry,QuoteConfirmation,OfflineJobPostRun,OfflineJobRecovery,OfflineJobSettlement,WalletRefund,WalletIntegrityAudit,OfflineJobStart};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=\AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));$tenant=$user=$project=$wallet=0;$checks=[];$pricing=tempnam(sys_get_temp_dir(),'DEMO-pricing-');
function expect515(string $name,callable $f):void{global $checks;if(!$f())throw new RuntimeException($name);$checks[]=$name;}
function reject515(string $name,callable $f):void{expect515($name,function()use($f){try{$f();}catch(DomainException|InvalidArgumentException|RuntimeException $e){return true;}return false;});}
/** Two independent PHP/PDO connections released at the same instant. */
function race515(string $body):array {
 $processes=[];$barrier=microtime(true)+.4;
 for($i=0;$i<2;$i++){
  $proc=proc_open(['php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));if(!is_resource($proc))throw new RuntimeException('race process unavailable');
  $code='<?php require "src/Db.php";require "src/Finance/ConfirmedJobReservation.php";require "src/Finance/OfflineJobSettlement.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();while(microtime(true)<'.var_export($barrier,true).')usleep(1000);'.$body;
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
 $quote=FixedJobQuoteRegistry::resolve('keyword_research',$pricing);$secret=random_bytes(32);$now=time();
 $data=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true)['inputs']['keyword_research']??null;
 if(!is_array($data))throw new RuntimeException('fixture missing');
 $prepare=function()use($db,$tenant,$user,$project,$data){$saved=Store::save($db,$tenant,$user,$project,'keyword_research',$data,bin2hex(random_bytes(16)));return [$saved['report_id'],JobBridge::prepare($db,$tenant,$user,$project,$saved['report_id'],$data)];};
 $reserve=function($job)use($db,$user,$project,$quote,$secret,$now){$token=QuoteConfirmation::issue($user,$project,$job,$quote,$now+600,$secret);return ConfirmedJobReservation::execute($db,$user,$project,$job,$quote,$token,$now,$secret);};
 $empty=Store::save($db,$tenant,$user,$project,'keyword_research',[],bin2hex(random_bytes(16)))['report_id'];reject515('empty report cannot become a billable job',fn()=>JobBridge::prepare($db,$tenant,$user,$project,$empty,[]));
 [$rid,$job]=$prepare();$id=$job['job_id'];
 expect515('report to validated durable job',fn()=>$job['status']==='VALIDATED'&&$id==='report-'.$rid);
 expect515('prepare replay same job',fn()=>JobBridge::prepare($db,$tenant,$user,$project,$rid,$data)===$job);
 reject515('changed input rejected',fn()=>JobBridge::prepare($db,$tenant,$user,$project,$rid,['rows'=>[]]));
 reject515('cross user report denied',fn()=>JobBridge::prepare($db,$tenant,$user+999999,$project,$rid,$data));
 $expired=QuoteConfirmation::issue($user,$project,$id,$quote,$now-1,$secret);
 reject515('expired confirmation no reserve',fn()=>ConfirmedJobReservation::execute($db,$user,$project,$id,$quote,$expired,$now,$secret));
 $boundary=QuoteConfirmation::issue($user,$project,$id,$quote,$now,$secret);reject515('expiry exact boundary rejected',fn()=>ConfirmedJobReservation::execute($db,$user,$project,$id,$quote,$boundary,$now,$secret));
 $token=QuoteConfirmation::issue($user,$project,$id,$quote,$now+600,$secret);
 $race=race515('echo json_encode(\\AIVisiory\\Finance\\ConfirmedJobReservation::execute($db,'.implode(',',array_map(fn($v)=>var_export($v,true),[$user,$project,$id,$quote,$token,$now,$secret])).'));');
 expect515('concurrent confirmation reserves exactly once',fn()=>count(array_filter($race,fn($r)=>!$r['replayed']))===1&&$race[0]['operation_id']===$race[1]['operation_id']);
 $op=$race[0];expect515('reserve replay',fn()=>$reserve($id)['replayed']);
 $gateway=new OfflineServiceGateway(__DIR__.'/../../config/services.json');
 $run=OfflineJobRunner::runQueued($db,$gateway,$user,$project,$id);expect515('worker executes workbench input',fn()=>$run['status']==='SUCCEEDED');
 reject515('duplicate claim denied',fn()=>OfflineJobRunner::runQueued($db,$gateway,$user,$project,$id));
 $race=race515('echo json_encode(\\AIVisiory\\Finance\\OfflineJobSettlement::settle($db,'.implode(',',array_map(fn($v)=>var_export($v,true),[$user,$project,$id])).'));');
 expect515('concurrent settlement charges exactly once',fn()=>count(array_filter($race,fn($r)=>!$r['replayed']))===1);
 $settled=OfflineJobPostRun::afterRun($db,$user,$project,$id,'SUCCEEDED');expect515('verified completion charges mock cents',fn()=>$race[0]['charged_cents']===125&&$settled['result']['state']==='CHARGED');
 expect515('settle replay no duplicate charge',fn()=>OfflineJobSettlement::settle($db,$user,$project,$id)['replayed']);
 expect515('confirm replay after charge',fn()=>$reserve($id)['state']==='CHARGED');
 WalletRefund::credit($db,$user,$op['operation_id'],50,'demo-refund-key-001');
 expect515('refund replay',fn()=>WalletRefund::credit($db,$user,$op['operation_id'],50,'demo-refund-key-001')['replayed']);
 reject515('refund changed replay rejected',fn()=>WalletRefund::credit($db,$user,$op['operation_id'],51,'demo-refund-key-001'));
 reject515('refund above remaining charge rejected',fn()=>WalletRefund::credit($db,$user,$op['operation_id'],76,'demo-refund-key-002'));
 WalletRefund::credit($db,$user,$op['operation_id'],75,'demo-refund-key-002');
 [$rid,$job]=$prepare();$reserve($job['job_id']);$cancel=OfflineJobCancellation::cancel($db,$user,$project,$job['job_id']);expect515('cancel releases reserve',fn()=>$cancel['billing']['result']['state']==='CANCELLED');
 expect515('cancel replay',fn()=>OfflineJobCancellation::cancel($db,$user,$project,$job['job_id'])['job']['status']==='REJECTED');
 [$rid,$job]=$prepare();$reserve($job['job_id']);OfflineJobStart::claim($db,$user,$project,$job['job_id']);
 reject515('uncertain running job cannot cancel',fn()=>OfflineJobCancellation::cancel($db,$user,$project,$job['job_id']));
 expect515('worker crash keeps reserve pending review',fn()=>OfflineJobRecovery::reconcile($db,$user,$project,$job['job_id'])['decision']==='MANUAL_REVIEW');
 // Worker definitively ended: simulated deadline/failure, then recover after a crash before release.
 MySqlOfflineJobRepository::advance($db,$user,$project,$job['job_id'],2,'FAILED','EXECUTION_TIMEOUT');
 expect515('definite timeout releases reserve',fn()=>OfflineJobRecovery::reconcile($db,$user,$project,$job['job_id'])['state']==='CANCELLED');
 $audit=WalletIntegrityAudit::inspect($db,$wallet);expect515('ledger integrity after charge refund cancel timeout',fn()=>$audit['ok']);
 expect515('final DEMO balance unchanged',fn()=>$audit['available_cents']===5000);
 require_once __DIR__.'/../../src/Services/OfflineJobBatchWorker.php';require_once __DIR__.'/../../src/Services/QueueHealth.php';
 for($i=0;$i<50;$i++)$prepare();$start=microtime(true);
 $batch=\AIVisiory\Services\OfflineJobBatchWorker::drain($db,$gateway,$user,$project,50);$seconds=microtime(true)-$start;
 expect515('bounded queue drains 50 local jobs',fn()=>$batch['scanned']===50&&$batch['succeeded']===50&&$batch['failed_or_unresolved']===0);
 expect515('second queue drain executes nothing',fn()=>\AIVisiory\Services\OfflineJobBatchWorker::drain($db,$gateway,$user,$project,50)['scanned']===0);
 $health=\AIVisiory\Services\QueueHealth::inspect($db);expect515('queue health counters readable',fn()=>isset($health['queue_counts']['SUCCEEDED']));
 file_put_contents(__DIR__.'/../../verification/v515/queue-load.json',json_encode(['scope'=>'Bounded single-worker local 50-job drain, NOT production load certification','jobs'=>50,'seconds'=>$seconds,'jobs_per_second'=>50/max(.001,$seconds),'replay_scanned'=>0,'health'=>$health],JSON_PRETTY_PRINT));
 file_put_contents(__DIR__.'/../../verification/v515/paid-workflow.json',json_encode(['scope'=>'DEMO local MySQL; no provider calls, no production prices','checks'=>$checks,'audit'=>$audit],JSON_PRETTY_PRINT));echo 'PASS '.count($checks)." paid workflow assertions\n";
}finally{
 if($wallet){$db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$user]);$db->prepare('DELETE FROM wallet_ledger WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_topups WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);}
 if($project){foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs','service_runs','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);unlink($pricing);
}
