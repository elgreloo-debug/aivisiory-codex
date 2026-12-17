<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
require_once __DIR__.'/../../src/Finance/ConfirmedJobReservation.php';
use AIVisiory\Services\{JobSupervisor as Supervisor,OfflineWorkerLimits as Limits,OfflineJobQueue as Q,MySqlOfflineJobRepository as R,OfflineJobLifecycle as L,OfflineJobResultStore as Results};
use AIVisiory\Finance\{ConfirmedJobReservation,QuoteConfirmation};
if(($argv[1]??'')==='--network'){
 // A trusted helper stuck in a read, even after its immediate parent exits.
 pcntl_signal(SIGTERM,SIG_IGN);
 $client=stream_socket_client($argv[2],$errno,$error,2);
 if(!$client)exit(3);
 fwrite($client,"ready\n");
 stream_set_timeout($client,10);
 fread($client,1);
 exit(0);
}
if(($argv[1]??'')==='--child'){
 $db=AIVisiory\Infrastructure\Db::connect();$u=(int)$argv[2];$p=(int)$argv[3];$table=$argv[4];if(!in_array($table,['tenant_memberships','project_memberships','stop'],true))exit(2);
 echo 'AIVISIORY_CHILD_DB '.$db->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";flush();
 file_put_contents($argv[5],(string)getmypid());
 $helper=proc_open([PHP_BINARY,__FILE__,'--network',$argv[6]],[], $pipes);
 if(!is_resource($helper))exit(4);
 if($table==='stop'){
  AIVisiory\Services\OfflineJobStop::request($db,$u,$p,$argv[7]);
  $check=$db->prepare('SELECT state,reserved_cents FROM billable_operations WHERE id=?');
  $check->execute([$argv[8]]);
  $op=$check->fetch(PDO::FETCH_ASSOC);
  if($argv[8]==='0'||($op['state']==='RUNNING'&&(int)$op['reserved_cents']===125))file_put_contents($argv[5].'.held','held');
 }else{
 $sql=$table==='tenant_memberships'?'UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE user_id=?':'UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND project_id=?';$db->prepare($sql)->execute($table==='tenant_memberships'?[$u]:[$u,$p]);
 }
 usleep(15000000);file_put_contents($argv[5].'.survived','unexpected');exit(0);
}
$f=new LargeDatasetFixture();$db=$f->db;$u=$f->user;$p=$f->projects[0];$n=0;$wallet=0;$temp=tempnam(sys_get_temp_dir(),'aiv-access-stop-');
function ras(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);$n++;}
$listener=stream_socket_server('tcp://127.0.0.1:0');
$address='tcp://'.stream_socket_get_name($listener,false);
try{
 $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',5000)")->execute([$u]);$wallet=(int)$db->lastInsertId();
 foreach([false,true] as $linked)foreach(['project_memberships','tenant_memberships','stop'] as $table){
  $id='stop-'.bin2hex(random_bytes(8));R::create($db,$u,$p,L::create($id,'keyword_research'));Q::enqueue($db,$u,$p,$id,['synthetic'=>true]);
  if($linked){$quote=['service_id'=>'keyword_research','currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>125];$secret=random_bytes(32);$now=time();$token=QuoteConfirmation::issue($u,$p,$id,$quote,$now+600,$secret);$reservation=ConfirmedJobReservation::execute($db,$u,$p,$id,$quote,$token,$now,$secret);}
  $q=$db->prepare('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id=?');$q->execute([$wallet]);$funds=$q->fetch(PDO::FETCH_ASSOC);
  $start=microtime(true);$run=Supervisor::runWithTrustedCommand($db,$u,$p,$id,6,Limits::command(__FILE__,['--child',(string)$u,(string)$p,$table,$temp,$address,$id,$linked?(string)$reservation['operation_id']:'0']),true);
  if($table==='stop'){
   ras($run['stop_confirmed']===true && $run['status']==='FAILED','confirmed stop');
   ras(is_file($temp.'.held'),'hold until stopped');
   unlink($temp.'.held');
   ras(R::read($db,$u,$p,$id)['stop_state']==='CONFIRMED','confirmation stored');
  }else{
  ras(($run['reason']??null)==='ACCESS_REVOKED','running revoke watchdog reason');ras($run['stop_confirmed']===true,'child stop confirmed');ras($run['status']==='RUNNING'&&$run['recovery']==='MANUAL_REVIEW','review hold preserved');ras(microtime(true)-$start<6,'stop before execution deadline');
  }
  $peer=stream_socket_accept($listener,1);
  ras(is_resource($peer),'network helper connected');
  stream_set_timeout($peer,1);
  ras(fgets($peer)==="ready\n",'helper started');
  fread($peer,1);
  ras(feof($peer),'network helper stopped with worker');
  fclose($peer);
  $pid=(int)file_get_contents($temp);ras($pid>0&&!posix_kill($pid,0),'own child no longer running');ras(!is_file($temp.'.survived'),'child did not continue');ras(Results::read($db,$u,$p,$id)===null,'no result');
  if($table==='stop'){
   if($linked){
    AIVisiory\Finance\OfflineJobPostRun::afterRun($db,$u,$p,$id,'FAILED');
    $q->execute([$wallet]);$after=$q->fetch(PDO::FETCH_ASSOC);
    ras($after['available_cents']==$funds['available_cents']+125 && $after['reserved_cents']==$funds['reserved_cents']-125,'one release');
    $q=$db->prepare("SELECT COUNT(*) FROM wallet_ledger WHERE operation_id=? AND event_type='RELEASE'");
    $q->execute([$reservation['operation_id']]);
    ras((int)$q->fetchColumn()===1,'no double release');
   }
  }else{
  ras(R::read($db,$u,$p,$id)['status']==='RUNNING','durable hold retained');
  $q->execute([$wallet]);ras($q->fetch(PDO::FETCH_ASSOC)===$funds,'no automatic fund release or charge');
  if($linked){$q=$db->prepare('SELECT state,reserved_cents,charged_cents FROM billable_operations WHERE id=?');$q->execute([$reservation['operation_id']]);$op=$q->fetch(PDO::FETCH_ASSOC);ras($op['state']==='RUNNING'&&(int)$op['reserved_cents']===125&&(int)$op['charged_cents']===0,'linked operation holds reserve pending explicit review');}
  }
  foreach(['project_memberships','tenant_memberships'] as $t)$db->prepare('UPDATE '.$t.' SET revoked_at=NULL WHERE user_id=?')->execute([$u]);
  // Test teardown only, after observed process death; not a production recovery policy.
  $db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=? AND job_id=?')->execute([$u,$id]);$db->prepare('DELETE FROM offline_analysis_job_inputs WHERE user_id=? AND job_id=?')->execute([$u,$id]);$db->prepare('DELETE FROM offline_analysis_jobs WHERE user_id=? AND job_id=?')->execute([$u,$id]);
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'PHP worker and SIGTERM-resistant TCP helper termination on project/tenant revocation,unlinked and DEMO-linked;revocation holds reserve,confirmed owner stop releases once']).PHP_EOL;
}finally{
 if(is_resource($peer??null))fclose($peer);fclose($listener);
 if($db->inTransaction())$db->rollBack();foreach(['project_memberships','tenant_memberships'] as $t)$db->prepare('UPDATE '.$t.' SET revoked_at=NULL WHERE user_id=?')->execute([$u]);
 $db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$u]);
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $t)$db->prepare('DELETE FROM '.$t.' WHERE project_id=?')->execute([$p]);
 if($wallet){foreach(['wallet_ledger','billable_operations'] as $t)$db->prepare('DELETE FROM '.$t.' WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);}$f->cleanup();foreach([$temp,$temp.'.survived',$temp.'.held'] as $path)if(is_file($path))unlink($path);
}
