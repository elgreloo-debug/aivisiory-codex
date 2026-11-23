<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/Finance/WalletReservationRepository.php';require_once __DIR__.'/../../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Finance\{WalletReservationRepository as W,WalletIntegrityAudit as Audit};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_ISOLATED_FAULT_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
if($argc!==3||!in_array($argv[1],['mysql','network','soak','soak-child'],true)||!preg_match('~^verification/db-network-soak-2026-11-15/(mysql|network|soak)$~D',$argv[2]))exit(2);
$mode=$argv[1];$dir=dirname(__DIR__,2).'/'.$argv[2];$snapshot=['currency'=>'USD','service_id'=>'seo_audit','client_price_cents'=>1,'price_status'=>'ESTIMATE_VERIFIED_INPUTS'];
if($mode==='soak-child'){
 $meta=json_decode(file_get_contents($dir.'/fixture.json'),true);$db=Db::connect();$end=microtime(true)+60;$cycles=0;$maximum=0.;
 while(microtime(true)<$end){$start=microtime(true);$op=W::reserve($db,$meta['user'],'seo_audit',bin2hex(random_bytes(16)),1,$snapshot);W::cancel($db,$meta['user'],$op['operation_id']);$cycles++;$maximum=max($maximum,microtime(true)-$start);usleep(250000);}
 echo json_encode(['cycles'=>$cycles,'max_cycle_seconds'=>$maximum]).PHP_EOL;exit;
}
$f=new LargeDatasetFixture();$db=$f->db;$wallet=0;$checks=0;$processes=[];
function fw(bool $v):void{global $checks;if(!$v)throw new RuntimeException('FAULT_WALLET_CHECK_FAILED');$checks++;}
try{
 $tag=bin2hex(random_bytes(8));$db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',5000)")->execute([$f->user]);$wallet=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO wallet_topups(wallet_id,provider_order_id,provider_capture_id,amount_cents,currency,state,idempotency_key) VALUES(?,?,?,5000,'USD','COMPLETED',?)")->execute([$wallet,'DEMO-order-'.$tag,'DEMO-capture-'.$tag,$tag]);$topup=(int)$db->lastInsertId();$db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference) VALUES(?,?,'TOPUP',5000,0,?)")->execute([$wallet,'topup:'.$topup,'DEMO-capture-'.$tag]);
 if($mode==='soak'){
  file_put_contents($dir.'/fixture.json',json_encode(['user'=>$f->user]));$start=microtime(true);
  for($i=0;$i<4;$i++){$proc=proc_open(['php','-d','zend.exception_ignore_args=1',__FILE__,'soak-child',$argv[2]],[1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($proc))throw new RuntimeException('SOAK_CHILD_FAILED');$processes[]=[$proc,$pipes];}
  $writers=[];foreach($processes as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);fw(proc_close($proc)===0&&$err==='');$writers[]=json_decode(trim($out),true,16,JSON_THROW_ON_ERROR);}$processes=[];
  $seconds=microtime(true)-$start;$cycles=array_sum(array_column($writers,'cycles'));$audit=Audit::inspect($db,$wallet);fw($seconds>=60&&$seconds<100);fw(min(array_column($writers,'cycles'))>=10);fw($audit['ok']&&$audit['available_cents']===5000);fw((int)$db->query('SELECT reserved_cents FROM wallet_accounts WHERE id='.$wallet)->fetchColumn()===0);fw((int)$db->query('SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id='.$wallet)->fetchColumn()===1+2*$cycles);
  $result=['status'=>'PASS','checks'=>$checks,'seconds'=>$seconds,'writers'=>4,'reserve_cancel_cycles'=>$cycles,'writer_metrics'=>$writers,'ledger_integrity'=>true,'scope'=>'60-second bounded concurrent soak, not long-duration production certification'];
 }else{
  $snapshot['client_price_cents']=125;$op=W::reserve($db,$f->user,'seo_audit',$tag,125,$snapshot);$db->beginTransaction();$db->exec('UPDATE wallet_accounts SET available_cents=available_cents-1 WHERE id='.$wallet);
  file_put_contents($dir.'/ready.json',json_encode(['mode'=>$mode,'durable_reservation'=>125]));$deadline=microtime(true)+150;
  while(!is_file($dir.'/continue')&&microtime(true)<$deadline)usleep(100000);
  fw(is_file($dir.'/continue'));try{$db->commit();throw new RuntimeException('EXPECTED_LOST_CONNECTION');}catch(PDOException $e){fw(in_array((int)($e->errorInfo[1]??0),[2006,2013],true));}
  if($original=getenv('AIVISIORY_FAULT_ORIGINAL_DSN'))putenv('AIVISIORY_DSN='.$original);
  $db=Db::connect();$f->db=$db;$audit=Audit::inspect($db,$wallet);fw($audit['ok']&&$audit['available_cents']===4875);fw((int)$db->query('SELECT reserved_cents FROM wallet_accounts WHERE id='.$wallet)->fetchColumn()===125);
  // Crash recovery oracle: the committed reserve survives, but the interrupted
  // transaction must not leave a second debit or an extra ledger event.
  $durable=$db->prepare('SELECT id,state,reserved_cents,charged_cents FROM billable_operations WHERE wallet_id=? AND idempotency_key=?');
  $durable->execute([$wallet,$tag]);$durableRow=$durable->fetch(PDO::FETCH_ASSOC);
  fw(is_array($durableRow)&&(int)$durableRow['id']===$op['operation_id']&&$durableRow['state']==='RESERVED'&&(int)$durableRow['reserved_cents']===125&&(int)$durableRow['charged_cents']===0);
  $ledgerBefore=$db->prepare('SELECT event_type,available_delta_cents,reserved_delta_cents FROM wallet_ledger WHERE wallet_id=? ORDER BY id');
  $ledgerBefore->execute([$wallet]);$eventsBefore=$ledgerBefore->fetchAll(PDO::FETCH_ASSOC);
  fw(count($eventsBefore)===2&&$eventsBefore[0]['event_type']==='TOPUP'&&$eventsBefore[1]['event_type']==='RESERVE');
  fw((int)$eventsBefore[1]['available_delta_cents']===-125&&(int)$eventsBefore[1]['reserved_delta_cents']===125);
  $again=W::reserve($db,$f->user,'seo_audit',$tag,125,$snapshot);fw($again['replayed']&&$again['operation_id']===$op['operation_id']);W::cancel($db,$f->user,$op['operation_id']);fw(W::cancel($db,$f->user,$op['operation_id'])['replayed']);$audit=Audit::inspect($db,$wallet);fw($audit['ok']&&$audit['available_cents']===5000);fw((int)$db->query('SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id='.$wallet)->fetchColumn()===3);
  $result=['status'=>'PASS','mode'=>$mode,'checks'=>$checks,'committed_reservation_survived'=>true,'uncommitted_change_rolled_back'=>true,'reserve_replay_same_operation'=>true,'release_once'=>true,'business_commit_not_retried'=>true];
 }
 file_put_contents($dir.'/result.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
}finally{
 foreach($processes as [$proc,$pipes])if(is_resource($proc))proc_terminate($proc);
 // The instance belongs only to this drill. On unexpected DB failure retain it for diagnosis.
 if($db->inTransaction())$db->rollBack();
 if($wallet){foreach(['wallet_ledger','billable_operations','wallet_topups'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);}$f->cleanup();
}
