<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Finance/ConfirmedJobReservation.php';
require_once __DIR__.'/../../src/Finance/OfflineJobStart.php';
require_once __DIR__.'/../../src/Finance/OfflineJobRecovery.php';
require_once __DIR__.'/../../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\{QuoteConfirmation,ConfirmedJobReservation,OfflineJobStart,OfflineJobRecovery,WalletIntegrityAudit};
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\MySqlOfflineJobRepository as Repo;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
if(($argv[1]??'')==='--own-worker'){
 if($argc!==6)exit(2);[$user,$project,$wallet]=array_map('intval',array_slice($argv,2,3));$job=$argv[5];
 $db=AIVisiory\Infrastructure\Db::connect();OfflineJobStart::claim($db,$user,$project,$job);$db->beginTransaction();$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents-1 WHERE id=?')->execute([$wallet]);
 echo json_encode(['pid'=>getmypid(),'state'=>'RUNNING','transaction'=>'OWN_UNCOMMITTED']).PHP_EOL;flush();fgets(STDIN);$db->rollBack();exit(0);
}
$f=new LargeDatasetFixture();$db=$f->db;$wallet=0;$child=null;$pipes=[];$n=0;
function wl(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
try{
 $tag=bin2hex(random_bytes(8));$project=$f->projects[0];$db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',5000)")->execute([$f->user]);$wallet=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_topups(wallet_id,provider_order_id,provider_capture_id,amount_cents,currency,state,idempotency_key) VALUES(?,?,?,5000,'USD','COMPLETED',?)")->execute([$wallet,'DEMO-order-'.$tag,'DEMO-capture-'.$tag,$tag]);$topup=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference) VALUES(?,?,'TOPUP',5000,0,?)")->execute([$wallet,'topup:'.$topup,'DEMO-capture-'.$tag]);
 $data=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true)['inputs']['keyword_research'];$saved=Store::save($db,$f->tenant,$f->user,$project,'keyword_research',$data,bin2hex(random_bytes(16)));$job=JobBridge::prepare($db,$f->tenant,$f->user,$project,$saved['report_id'],$data);
 $quote=['service_id'=>'keyword_research','currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>125];$secret=random_bytes(32);$now=time();$token=QuoteConfirmation::issue($f->user,$project,$job['job_id'],$quote,$now+600,$secret);ConfirmedJobReservation::execute($db,$f->user,$project,$job['job_id'],$quote,$token,$now,$secret);
 $child=proc_open([PHP_BINARY,'-d','zend.exception_ignore_args=1',__FILE__,'--own-worker',(string)$f->user,(string)$project,(string)$wallet,$job['job_id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 wl(is_resource($child),'own child created');stream_set_timeout($pipes[1],10);$ready=json_decode((string)fgets($pipes[1]),true,16,JSON_THROW_ON_ERROR);$status=proc_get_status($child);wl($status['running']&&$ready['pid']===$status['pid']&&$ready['state']==='RUNNING','exact own worker identity');
 wl(Repo::read($db,$f->user,$project,$job['job_id'])['status']==='RUNNING','durable RUNNING before kill');
 wl(proc_terminate($child,9),'kill only proc-open child');$until=microtime(true)+5;
 do{$status=proc_get_status($child);if(!$status['running'])break;usleep(10000);}while(microtime(true)<$until);
 wl(!$status['running']&&$status['signaled']&&$status['termsig']===9,'own worker stop confirmed');foreach($pipes as $p)fclose($p);$pipes=[];proc_close($child);$child=null;
 $unlocked=false;
 for($i=0;$i<40;$i++){
  try{$db->beginTransaction();$q=$db->prepare('SELECT available_cents FROM wallet_accounts WHERE id=? FOR UPDATE NOWAIT');$q->execute([$wallet]);$value=(int)$q->fetchColumn();$db->commit();$unlocked=true;break;}
  catch(PDOException $e){if($db->inTransaction())$db->rollBack();if((int)($e->errorInfo[1]??0)!==3572)throw $e;usleep(25000);}
 }
 wl($unlocked&&$value===4875,'own transaction rollback and row lock release');$audit=WalletIntegrityAudit::inspect($db,$wallet);wl($audit['ok']&&$audit['available_cents']===4875,'wallet conserved after process death');
 wl(Repo::read($db,$f->user,$project,$job['job_id'])['status']==='RUNNING','process death does not fabricate terminal success');$review=OfflineJobRecovery::reconcile($db,$f->user,$project,$job['job_id']);wl($review['decision']==='MANUAL_REVIEW','uncertain operation held for review');
 $q=$db->prepare("SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=? AND event_type='CHARGE'");$q->execute([$wallet]);wl((int)$q->fetchColumn()===0,'no charge or automatic execution');
 Repo::advance($db,$f->user,$project,$job['job_id'],2,'FAILED','OWN_PROCESS_STOP_CONFIRMED');$r=OfflineJobRecovery::reconcile($db,$f->user,$project,$job['job_id']);wl($r['state']==='CANCELLED','release only after exact stop and explicit terminal action');
 wl(OfflineJobRecovery::reconcile($db,$f->user,$project,$job['job_id'])['decision']==='ALREADY_RELEASED','repeat reconciliation idempotent');$audit=WalletIntegrityAudit::inspect($db,$wallet);wl($audit['ok']&&$audit['available_cents']===5000,'full own reserve restored');
 $q=$db->prepare("SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=? AND event_type='RELEASE'");$q->execute([$wallet]);wl((int)$q->fetchColumn()===1,'exactly one release');
 $next=Store::save($db,$f->tenant,$f->user,$project,'keyword_research',$data,bin2hex(random_bytes(16)));$nextJob=JobBridge::prepare($db,$f->tenant,$f->user,$project,$next['report_id'],$data);wl($nextJob['job_id']!==$job['job_id'],'explicit new request creates distinct job');
 wl(Repo::read($db,$f->user,$project,$job['job_id'])['status']==='FAILED','new request never resets interrupted job');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own durable local job and PHP child process killed inside existing container;not container/host loss or provider execution','real_provider_calls'=>0,'real_funds'=>false,'no_automatic_write_retry'=>true]).PHP_EOL;
}finally{
 if(is_resource($child)){proc_terminate($child,9);foreach($pipes as $p)if(is_resource($p))fclose($p);proc_close($child);}
 if($db->inTransaction())$db->rollBack();
 if($wallet){$db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$f->user]);foreach(['wallet_ledger','billable_operations','wallet_topups'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);}
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$f->projects[0]]);$f->cleanup();
}
