<?php
declare(strict_types=1);
/** Destructive only to its own freshly created test user. Requires a disposable MySQL schema with sql/005_wallet_ledger.sql applied. */
require_once __DIR__.'/../../src/Finance/WalletReservationRepository.php';
use AIVisiory\Finance\WalletReservationRepository as Wallet;
function check142(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$dsn=getenv('AIV_TEST_MYSQL_DSN');$user=getenv('AIV_TEST_MYSQL_USER');$pass=getenv('AIV_TEST_MYSQL_PASSWORD');
if(!$dsn){fwrite(STDERR,"SKIP: set AIV_TEST_MYSQL_DSN for disposable MySQL integration database\n");exit(77);}
if(!str_starts_with($dsn,'mysql:'))throw new RuntimeException('MySQL DSN required');
$db=new PDO($dsn,$user?:'', $pass?:'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
check142($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql','MySQL required');
$uid=random_int(100000000,2000000000);$key='v142:'.bin2hex(random_bytes(16));$snap=['currency'=>'USD','service_id'=>'seo_audit','client_price_cents'=>1000,'price_status'=>'ESTIMATE_VERIFIED_INPUTS'];
$wid=null;
try {
 $db->prepare('INSERT INTO wallet_accounts(user_id,currency,available_cents,reserved_cents) VALUES(?,?,?,0)')->execute([$uid,'USD',5000]);
 $wid=(int)$db->lastInsertId();
 $a=Wallet::reserve($db,$uid,'seo_audit',$key,1000,$snap);$b=Wallet::reserve($db,$uid,'seo_audit',$key,1000,$snap);
 check142(!$a['replayed']&&$b['replayed']&&$a['operation_id']===$b['operation_id'],'reserve replay must be stable');
 try {Wallet::reserve($db,$uid,'seo_audit',$key,999,array_replace($snap,['client_price_cents'=>999]));throw new RuntimeException('conflicting idempotency accepted');}catch(DomainException $e){check142($e->getMessage()==='IDEMPOTENCY_CONFLICT','wrong replay error');}
 $op=$a['operation_id'];Wallet::start($db,$uid,$op);
 try {Wallet::start($db,$uid,$op);throw new RuntimeException('duplicate dispatch accepted');}catch(DomainException $e){check142($e->getMessage()==='OPERATION_NOT_DISPATCHABLE','wrong duplicate dispatch error');}
 try {Wallet::settle($db,$uid,$op,1001);throw new RuntimeException('overcharge accepted');}catch(DomainException $e){check142($e->getMessage()==='CHARGE_EXCEEDS_RESERVATION','wrong overcharge error');}
 // Rejected overcharge must roll back atomically: no ledger event or balance mutation.
 $beforeRejected=$db->query('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id='.$wid)->fetch(PDO::FETCH_ASSOC);
 check142((int)$beforeRejected['available_cents']===4000&&(int)$beforeRejected['reserved_cents']===1000,'overcharge preserves reserved balance');
 check142((int)$db->query('SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id='.$wid)->fetchColumn()===1,'overcharge creates no ledger event');
 $beforeState=$db->query('SELECT state,reserved_cents,charged_cents FROM billable_operations WHERE id='.(int)$op)->fetch(PDO::FETCH_ASSOC);
 check142($beforeState['state']==='RUNNING'&&(int)$beforeState['reserved_cents']===1000&&(int)$beforeState['charged_cents']===0,'overcharge leaves operation running');
 $c=Wallet::settle($db,$uid,$op,600);$d=Wallet::settle($db,$uid,$op,600);check142(!$c['replayed']&&$d['replayed'],'settle replay');
 try {Wallet::settle($db,$uid,$op,700);throw new RuntimeException('different repeat charge accepted');}catch(DomainException $e){check142($e->getMessage()==='SETTLEMENT_REPLAY_CONFLICT','wrong settlement replay error');}
 $row=$db->query('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id='.$wid)->fetch(PDO::FETCH_ASSOC);
 check142((int)$row['available_cents']===4400&&(int)$row['reserved_cents']===0,'wallet invariant');
 $ledger=$db->query('SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id='.$wid)->fetchColumn();check142((int)$ledger===2,'exactly one reserve and settle ledger event');
 $key2='v142:'.bin2hex(random_bytes(16));$r=Wallet::reserve($db,$uid,'seo_audit',$key2,1000,$snap);Wallet::cancel($db,$uid,$r['operation_id']);$again=Wallet::cancel($db,$uid,$r['operation_id']);check142($again['replayed'],'cancel replay');
 $row=$db->query('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id='.$wid)->fetch(PDO::FETCH_ASSOC);check142((int)$row['available_cents']===4400&&(int)$row['reserved_cents']===0,'cancel balance invariant');
 // A cancelled reservation cannot be dispatched or charged, even after repeated requests.
 try {Wallet::start($db,$uid,$r['operation_id']);throw new RuntimeException('cancelled operation dispatched');}
 catch(DomainException $e){check142($e->getMessage()==='OPERATION_NOT_DISPATCHABLE','cancelled dispatch error');}
 try {Wallet::settle($db,$uid,$r['operation_id'],1);throw new RuntimeException('cancelled operation charged');}
 catch(DomainException $e){check142($e->getMessage()==='OPERATION_NOT_RUNNING','cancelled settlement error');}
 // Cancelled reservation is immutable: its key cannot be reused for another quote.
 try {Wallet::reserve($db,$uid,'seo_audit',$key2,999,array_replace($snap,['client_price_cents'=>999]));throw new RuntimeException('cancelled key reused for changed quote');}
 catch(DomainException $e){check142($e->getMessage()==='IDEMPOTENCY_CONFLICT','cancelled quote conflict');}
 $cancelReplay=Wallet::reserve($db,$uid,'seo_audit',$key2,1000,$snap);
 check142($cancelReplay['replayed']&&$cancelReplay['operation_id']===$r['operation_id']&&$cancelReplay['state']==='CANCELLED','cancelled reservation replay cannot recreate reservation');
 $cancelled=$db->query('SELECT state,reserved_cents,charged_cents FROM billable_operations WHERE id='.(int)$r['operation_id'])->fetch(PDO::FETCH_ASSOC);
 check142($cancelled['state']==='CANCELLED'&&(int)$cancelled['reserved_cents']===0&&(int)$cancelled['charged_cents']===0,'cancelled operation remains uncharged');
 check142((int)$db->query('SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id='.$wid)->fetchColumn()===4,'rejected cancelled operation adds no ledger events');

 echo "PASS: MySQL wallet reserve, replay, conflicts, dispatch claim, settle, overcharge, ledger, cancel\n";
}finally{
 if($wid!==null){
 $db->prepare('DELETE FROM wallet_reconciliation_audit WHERE wallet_id=?')->execute([$wid]);
 $db->prepare('DELETE FROM wallet_ledger WHERE wallet_id=?')->execute([$wid]);$db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$wid]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wid]);
 }
}
