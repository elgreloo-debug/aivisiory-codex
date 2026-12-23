<?php
declare(strict_types=1);
use AIVisiory\Finance\{SpendingLimit,WalletReservationRepository as Wallet,WalletReadRepository,WalletRefund,WalletPage,CommercialReport};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../../src/Db.php';
foreach(['WalletReservationRepository','WalletReadRepository','WalletRefund','WalletPage','CommercialReport'] as $class)
 require_once __DIR__."/../../src/Finance/$class.php";
$db=AIVisiory\Infrastructure\Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
function verifyBudget(bool $ok):void{if(!$ok)throw new RuntimeException('budget line '.debug_backtrace(0,1)[0]['line']);}
function rejectBudget(callable $op,string $error):void{
 try{$op();}catch(DomainException|InvalidArgumentException $e){if($e->getMessage()===$error)return;throw $e;}
 throw new RuntimeException('Expected '.$error);
}
$uid=random_int(100000000,2000000000);
$db->prepare('INSERT INTO wallet_accounts(user_id,available_cents) VALUES(?,5000)')->execute([$uid]);
$wid=(int)$db->lastInsertId();
$service='budget_'.bin2hex(random_bytes(4));
$read=fn()=>WalletReadRepository::read($db,$uid);
$reserve=fn($key,$price)=>Wallet::reserve($db,$uid,$service,$key,$price,['service_id'=>$service,'price_status'=>'ESTIMATE_VERIFIED_INPUTS','currency'=>'USD','client_price_cents'=>$price]);
$key=bin2hex(random_bytes(16));
try{
 foreach(['-1','1.234','1e2','1000000.01',null,[]] as $bad)rejectBudget(fn()=>SpendingLimit::cents($bad),'INVALID_LIMIT');
 $version=(string)$read()['budget']['version'];
 SpendingLimit::update($db,$uid,'10,00',$version);
 rejectBudget(fn()=>SpendingLimit::update($db,$uid,'',$version),'STALE_LIMIT');
 $id=$reserve($key,1000)['operation_id'];
 verifyBudget($reserve($key,1000)['replayed']);
 rejectBudget(fn()=>$reserve($key.'a',1),'MONTHLY_LIMIT_EXCEEDED');
 Wallet::start($db,$uid,$id);
 Wallet::settle($db,$uid,$id,700);
 $hold=$reserve($key.'b',300)['operation_id'];
 Wallet::cancel($db,$uid,$hold);
 WalletRefund::credit($db,$uid,$id,100,$key);
 $data=$read();
 verifyBudget($data['budget']['used']===700 && $data['available_cents']===4400);
 rejectBudget(fn()=>$reserve($key.'c',301),'MONTHLY_LIMIT_EXCEEDED');
 foreach(['ru','uk','en'] as $lang)verifyBudget(str_contains(WalletPage::render($data,$lang,'test'),'id="monthly-limit"'));
 SpendingLimit::update($db,$uid,'0',(string)$data['budget']['version']);
 rejectBudget(fn()=>$reserve($key.'d',1),'MONTHLY_LIMIT_EXCEEDED');
 SpendingLimit::update($db,$uid,'',(string)$read()['budget']['version']);
 verifyBudget($read()['budget']['limit']===null);
 $month=gmdate('Y-m');
 $run=fn($costs)=>CommercialReport::month($db,$month,$costs)['services'][$service];
 verifyBudget($run([])['margin_percent']===null);
 $row=$run([$service=>1800000]);
 verifyBudget($row['net_cents']===600 && $row['meets_target'] && $row['margin_percent']===70.0);
 verifyBudget(!$run([$service=>1800001])['meets_target']);
 $before=CommercialReport::month($db,$month)['funding_not_revenue'];
 $q=$db->prepare("INSERT INTO wallet_topups(wallet_id,idempotency_key,amount_cents,state,completed_at) VALUES(?,?,1000,'COMPLETED',UTC_TIMESTAMP())");
 foreach([1,2] as $i)$q->execute([$wid,$key.$i]);
 $after=CommercialReport::month($db,$month)['funding_not_revenue'];
 verifyBudget($after['repeat_payments']===$before['repeat_payments']+1&&$after['deposits']===$before['deposits']+2000&&$run([])['net_cents']===600);
 echo "PASS budget, replay, cancellation, refund, monthly margin, missing costs and repeat funding\n";
}finally{
 foreach(['wallet_topups','wallet_ledger','billable_operations'] as $table)$db->prepare("DELETE FROM $table WHERE wallet_id=?")->execute([$wid]);
 $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wid]);
}
