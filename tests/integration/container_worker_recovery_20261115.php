<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Finance/ConfirmedJobReservation.php';
require_once __DIR__.'/../../src/Finance/FixedJobQuoteRegistry.php';
require_once __DIR__.'/../../src/Finance/OfflineJobStart.php';
require_once __DIR__.'/../../src/Finance/OfflineJobRecovery.php';
require_once __DIR__.'/../../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\{FixedJobQuoteRegistry,QuoteConfirmation,ConfirmedJobReservation,OfflineJobStart,OfflineJobRecovery,WalletIntegrityAudit};
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\MySqlOfflineJobRepository as Repo;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
if($argc!==3||!in_array($argv[1],['kill','oom','verify'],true)||!preg_match('~^verification/worker-recovery-2026-11-15/(kill|oom)$~D',$argv[2]))exit(2);
$dir=dirname(__DIR__,2).'/'.$argv[2];
if($argv[1]!=='verify'){
 if(file_exists($dir.'/ready.json'))throw new RuntimeException('NEW_PROOF_REQUIRED');
 $f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$tag=bin2hex(random_bytes(8));
 $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',5000)")->execute([$f->user]);$wallet=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_topups(wallet_id,provider_order_id,provider_capture_id,amount_cents,currency,state,idempotency_key) VALUES(?,?,?,5000,'USD','COMPLETED',?)")->execute([$wallet,'DEMO-order-'.$tag,'DEMO-capture-'.$tag,$tag]);$topup=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference) VALUES(?,?,'TOPUP',5000,0,?)")->execute([$wallet,'topup:'.$topup,'DEMO-capture-'.$tag]);
 $data=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true)['inputs']['keyword_research'];$saved=Store::save($db,$f->tenant,$f->user,$p,'keyword_research',$data,bin2hex(random_bytes(16)));$job=JobBridge::prepare($db,$f->tenant,$f->user,$p,$saved['report_id'],$data);
 $quote=['service_id'=>'keyword_research','currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>125];$secret=random_bytes(32);$now=time();$token=QuoteConfirmation::issue($f->user,$p,$job['job_id'],$quote,$now+600,$secret);$reserve=ConfirmedJobReservation::execute($db,$f->user,$p,$job['job_id'],$quote,$token,$now,$secret);OfflineJobStart::claim($db,$f->user,$p,$job['job_id']);
 $db->beginTransaction();$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents-1 WHERE id=?')->execute([$wallet]);
 if(getenv('AIVISIORY_TEST_SCRATCH')==='YES'){
  // This probe must never fill a host filesystem.
  if(disk_total_space('/scratch')!==8388608.0||!preg_match('~ /scratch tmpfs ~',file_get_contents('/proc/mounts')))
   throw new RuntimeException('EXPECTED_ISOLATED_TMPFS');
  [$quota,$period]=explode(' ',trim(file_get_contents('/sys/fs/cgroup/cpu.max')));
  if((int)$quota<=0||(int)$quota!==(int)$period)throw new RuntimeException('EXPECTED_ONE_CPU');
  $path='/scratch/probe';
  $bytes=@file_put_contents($path,str_repeat('x',9*1024*1024));
  if($bytes===9437184||disk_free_space('/scratch')!==0.0)throw new RuntimeException('EXPECTED_SCRATCH_LIMIT');
  unlink($path);
  if(file_put_contents($path,'ok')!==2||file_get_contents($path)!=='ok')throw new RuntimeException('SCRATCH_NOT_RECOVERED');
  unlink($path);
 }
 file_put_contents($dir.'/ready.json',json_encode(['tenant'=>$f->tenant,'user'=>$f->user,'other'=>$f->other,'projects'=>$f->projects,'wallet'=>$wallet,'job'=>$job['job_id'],'operation'=>$reserve['operation_id'],'hostname'=>gethostname(),'mode'=>$argv[1]]));
 if($argv[1]==='oom'){
  sleep(2);
  ini_set('memory_limit','-1');
  $blocks=[];
  // Exercise sustained pressure within this disposable container only.
  for($i=0;$i<96;$i++){
   $blocks[]=str_repeat('x',4*1024*1024);
   usleep(20000);
  }
  throw new RuntimeException('EXPECTED_CONTAINER_OOM');
 }
 sleep(120);throw new RuntimeException('EXPECTED_EXTERNAL_KILL');
}
$meta=json_decode(file_get_contents($dir.'/ready.json'),true,32,JSON_THROW_ON_ERROR);$stop=json_decode(file_get_contents($dir.'/stopped.json'),true,32,JSON_THROW_ON_ERROR);
if($stop['running']!==false||$stop['exit_code']!==137||!hash_equals((string)$meta['hostname'],(string)($stop['container_hostname']??''))||!preg_match('/^[a-f0-9]{64}$/D',(string)($stop['container_id']??''))||($meta['mode']==='oom'&&$stop['oom_killed']!==true))throw new RuntimeException('CONFIRMED_OWN_CONTAINER_STOP_REQUIRED mode='.$meta['mode'].' running='.json_encode($stop['running']).' exit='.$stop['exit_code'].' cid='.substr($stop['container_id'],0,12).' hostname='.$meta['hostname'].' oom='.json_encode($stop['oom_killed']));
$f=(new ReflectionClass(LargeDatasetFixture::class))->newInstanceWithoutConstructor();$f->db=AIVisiory\Infrastructure\Db::connect();foreach(['tenant','user','other','projects'] as $key)$f->$key=$meta[$key];$db=$f->db;$p=$f->projects[0];$user=$f->user;$wallet=$meta['wallet'];$checks=0;
function wr(bool $ok):void{global $checks;if(!$ok)throw new RuntimeException('WORKER_RECOVERY_FAILED');$checks++;}
try{
 $audit=WalletIntegrityAudit::inspect($db,$wallet);wr($audit['ok']&&$audit['available_cents']===4875); // uncommitted mutation rolled back
 wr(Repo::read($db,$user,$p,$meta['job'])['status']==='RUNNING');$r=OfflineJobRecovery::reconcile($db,$user,$p,$meta['job']);wr($r['decision']==='MANUAL_REVIEW');
 wr((int)$db->query("SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=$wallet AND event_type='CHARGE'")->fetchColumn()===0);
 // Operator/test action only AFTER the host attested this exact container stopped.
 Repo::advance($db,$user,$p,$meta['job'],2,'FAILED','CONTAINER_STOP_CONFIRMED');$r=OfflineJobRecovery::reconcile($db,$user,$p,$meta['job']);wr($r['state']==='CANCELLED');
 $r=OfflineJobRecovery::reconcile($db,$user,$p,$meta['job']);wr($r['decision']==='ALREADY_RELEASED');
 // Repeated recovery must be financially inert, including after a confirmed
 // worker crash: no second release, charge, or balance movement.
 $before=$db->query("SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id=$wallet")->fetch(PDO::FETCH_ASSOC);
 $ledgerCount=(int)$db->query("SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=$wallet")->fetchColumn();
 for($replay=0;$replay<3;$replay++){
  $again=OfflineJobRecovery::reconcile($db,$user,$p,$meta['job']);
  wr($again['decision']==='ALREADY_RELEASED'&&$again['replayed']===true);
 }
 $after=$db->query("SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id=$wallet")->fetch(PDO::FETCH_ASSOC);
 wr($before===$after&&$ledgerCount===(int)$db->query("SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=$wallet")->fetchColumn());
 wr((int)$db->query("SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=$wallet AND event_type='CHARGE'")->fetchColumn()===0);
 $audit=WalletIntegrityAudit::inspect($db,$wallet);wr($audit['ok']&&$audit['available_cents']===5000);wr((int)$db->query("SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=$wallet AND event_type='RELEASE'")->fetchColumn()===1);
 file_put_contents($dir.'/recovery.json',json_encode(['status'=>'PASS','checks'=>$checks,'mode'=>$meta['mode'],'transaction_rolled_back'=>true,'unknown_running_requires_review'=>true,'confirmed_stop_operator_release_once'=>true,'real_funds'=>false],JSON_PRETTY_PRINT));echo "PASS $checks {$meta['mode']} worker recovery checks\n";
}finally{
 $db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$user]);foreach(['wallet_ledger','billable_operations','wallet_topups'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$f->cleanup();
}
