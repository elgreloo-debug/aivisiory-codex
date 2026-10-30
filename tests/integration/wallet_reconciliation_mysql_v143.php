<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Finance/WalletReservationRepository.php';
use AIVisiory\Finance\WalletReservationRepository as Wallet;
$dsn=getenv('AIV_TEST_MYSQL_DSN');if(!$dsn){fwrite(STDERR,"SKIP: disposable MySQL required\n");exit(77);}
if(!str_starts_with($dsn,'mysql:'))throw new RuntimeException('MySQL required');
$db=new PDO($dsn,getenv('AIV_TEST_MYSQL_USER')?:'',getenv('AIV_TEST_MYSQL_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$uid=random_int(100000000,2000000000);$wid=null;
try{
 $db->prepare('INSERT INTO wallet_accounts(user_id,currency,available_cents,reserved_cents) VALUES(?,?,5000,0)')->execute([$uid,'USD']);$wid=(int)$db->lastInsertId();
 $snap=['currency'=>'USD','service_id'=>'seo_audit','client_price_cents'=>1000,'price_status'=>'ESTIMATE_VERIFIED_INPUTS'];
 $op=Wallet::reserve($db,$uid,'seo_audit','v143:'.bin2hex(random_bytes(16)),1000,$snap)['operation_id'];
 Wallet::start($db,$uid,$op);Wallet::flagForReview($db,$uid,$op);
 $a=Wallet::reconcile($db,$uid,$op,600,'test-reviewer','Provider request confirmed by independent test evidence');
 $b=Wallet::reconcile($db,$uid,$op,600,'test-reviewer','Provider request confirmed by independent test evidence');
 if($a['replayed']||!$b['replayed'])throw new RuntimeException('replay failure');
 $row=$db->query('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id='.$wid)->fetch(PDO::FETCH_ASSOC);
 if((int)$row['available_cents']!==4400||(int)$row['reserved_cents']!==0)throw new RuntimeException('balance mismatch');
 if((int)$db->query('SELECT COUNT(*) FROM wallet_reconciliation_audit WHERE wallet_id='.$wid)->fetchColumn()!==1)throw new RuntimeException('audit mismatch');
 echo "PASS: manual reconciliation atomicity and replay\n";
}finally{if($wid!==null){foreach(['wallet_reconciliation_audit','wallet_ledger','billable_operations','wallet_accounts'] as $table){if($table==='wallet_accounts'){$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wid]);}else{$db->prepare("DELETE FROM $table WHERE wallet_id=?")->execute([$wid]);}}}}
