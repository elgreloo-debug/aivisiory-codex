<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Finance/ConfirmedJobReservation.php';
require_once __DIR__.'/../../src/Finance/OfflineJobStart.php';
require_once __DIR__.'/../../src/Finance/OfflineJobSettlement.php';
require_once __DIR__.'/../../src/Finance/WalletIntegrityAudit.php';
require_once __DIR__.'/../../src/Services/OfflineJobResultStore.php';
use AIVisiory\Finance\{ConfirmedJobReservation,QuoteConfirmation,OfflineJobStart,OfflineJobSettlement,WalletIntegrityAudit};
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{MySqlOfflineJobRepository as Repo,OfflineJobResultStore as Results};
require_once __DIR__.'/../../src/Finance/MockWorkflow.php';
putenv('AIVISIORY_ENABLE_MOCK_WORKFLOW=YES');
$f=new LargeDatasetFixture();
\AIVisiory\Finance\MockWorkflow::guard($f->db);
$db=$f->db;$p=$f->projects[0];$u=$f->user;$wallet=0;$n=0;
function linkedCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function financialState(PDO $db,int $wallet):array{
 $out=[];foreach(['wallet_accounts','billable_operations','wallet_ledger'] as $table){$column=$table==='wallet_accounts'?'id':'wallet_id';$q=$db->prepare('SELECT * FROM '.$table.' WHERE '.$column.'=? ORDER BY id');$q->execute([$wallet]);$out[$table]=$q->fetchAll(PDO::FETCH_ASSOC);}return $out;
}
try{
 $tag=bin2hex(random_bytes(8));
 $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',5000)")->execute([$u]);$wallet=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_topups(wallet_id,provider_order_id,provider_capture_id,amount_cents,currency,state,idempotency_key) VALUES(?,?,?,5000,'USD','COMPLETED',?)")->execute([$wallet,'DEMO-order-'.$tag,'DEMO-capture-'.$tag,$tag]);$topup=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference) VALUES(?,?,'TOPUP',5000,0,?)")->execute([$wallet,'topup:'.$topup,'DEMO-capture-'.$tag]);
 foreach(['project_memberships','tenant_memberships'] as $membership){
  $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
  $save=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,bin2hex(random_bytes(16)));$job=JobBridge::prepare($db,$f->tenant,$u,$p,$save['report_id'],$data);$id=$job['job_id'];
  $quote=\AIVisiory\Finance\MockWorkflow::quote('decline_detection');$secret=random_bytes(32);$now=time();$token=QuoteConfirmation::issue($u,$p,$id,$quote,$now+600,$secret);
  ConfirmedJobReservation::execute($db,$u,$p,$id,$quote,$token,$now,$secret);$before=financialState($db,$wallet);
  $where=$membership==='project_memberships'?'tenant_id=? AND user_id=? AND project_id=?':'tenant_id=? AND user_id=?';$args=[$f->tenant,$u];if($membership==='project_memberships')$args[]=$p;
  $db->prepare('UPDATE '.$membership.' SET revoked_at=UTC_TIMESTAMP() WHERE '.$where)->execute($args);
  try{OfflineJobStart::claim($db,$u,$p,$id);throw new LogicException('REVOKED_LINKED_JOB_STARTED');}catch(RuntimeException $e){linkedCheck($e->getMessage()==='FORBIDDEN','revoked linked start denied');}
  linkedCheck(!$db->inTransaction(),'denial rolls back');linkedCheck(Repo::read($db,$u,$p,$id)===$job,'job unchanged');linkedCheck(financialState($db,$wallet)===$before,'wallet operation and ledger unchanged');linkedCheck(Results::read($db,$u,$p,$id)===null,'no result');
  $db->prepare('UPDATE '.$membership.' SET revoked_at=NULL WHERE '.$where)->execute($args);
  $claim=OfflineJobStart::claim($db,$u,$p,$id);linkedCheck($claim['record']['status']==='RUNNING','restored starts same job');
  $result=JobBridge::execute($claim['record'],$claim['input'],$p);$runningFunds=financialState($db,$wallet);
  $db->prepare('UPDATE '.$membership.' SET revoked_at=UTC_TIMESTAMP() WHERE '.$where)->execute($args);
  try{Results::complete($db,$u,$p,$id,$claim['record']['revision'],$result);throw new LogicException('REVOKED_LINKED_RESULT_COMMITTED');}catch(RuntimeException $e){linkedCheck($e->getMessage()==='FORBIDDEN','revoked linked result denied');}
  linkedCheck(!$db->inTransaction()&&Results::read($db,$u,$p,$id)===null,'no transaction or result after denied commit');
  linkedCheck(financialState($db,$wallet)===$runningFunds,'running reserve remains unchanged');
  linkedCheck(Repo::read($db,$u,$p,$id)===$claim['record'],'running job unchanged');
  $db->prepare('UPDATE '.$membership.' SET revoked_at=NULL WHERE '.$where)->execute($args);
  Results::complete($db,$u,$p,$id,$claim['record']['revision'],$result);
  $settle=OfflineJobSettlement::settle($db,$u,$p,$id);linkedCheck($settle['charged_cents']===125&&!$settle['replayed'],'test-only exact settlement');$charged=financialState($db,$wallet);
  linkedCheck(OfflineJobSettlement::settle($db,$u,$p,$id)['replayed'],'settlement replay');linkedCheck(financialState($db,$wallet)===$charged,'no duplicate debit');
  linkedCheck(WalletIntegrityAudit::inspect($db,$wallet)['ok']===true,'wallet conservation');
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>['project_memberships','tenant_memberships'],'scope'=>'Disposable DEMO wallet only;linked report start revocation and unchanged reserve,restoration,settlement replay;no production prices or customer charges']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();
 foreach(['project_memberships','tenant_memberships'] as $table)$db->prepare('UPDATE '.$table.' SET revoked_at=NULL WHERE tenant_id=? AND user_id=?')->execute([$f->tenant,$u]);
 if($wallet){$db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$u]);foreach(['wallet_ledger','billable_operations','wallet_topups'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);}
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$f->cleanup();
}
