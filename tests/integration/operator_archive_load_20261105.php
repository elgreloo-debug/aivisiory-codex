<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Finance/OperatorWalletQuery.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Finance\OperatorWalletQuery as Q;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=Db::connect();$u=$w=$admin=0;$tag=bin2hex(random_bytes(8));$ids=[];$times=[];$n=0;
function ol(bool $v,string $label):void{global $n;$n++;if(!$v)throw new RuntimeException($label);}
try{
 $email='archive-load-'.$tag.'@example.invalid';$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$email]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD')")->execute([$u]);$w=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'UNUSABLE_TEST_ONLY','UNUSABLE_TEST_ONLY','auditor')")->execute(['archive-'.$tag.'@example.invalid']);$admin=(int)$db->lastInsertId();
 $db->beginTransaction();$q=$db->prepare("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,charged_cents,state) VALUES(?,'DEMO_ARCHIVE_FIXTURE',?,'{}',125,125,?)");
 for($i=0;$i<10000;$i++){$q->execute([$w,$tag.'-'.$i,$i%2?'CANCELLED':'CHARGED']);$ids[]=(int)$db->lastInsertId();}
 $q=$db->prepare("INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,amount_cents,reason,result_json) VALUES(?,?,?,'DEMO_ARCHIVE_FIXTURE',0,?,'{}')");
 for($i=0;$i<10000;$i++)$q->execute([$admin,$ids[0],hash('sha256',$tag.$i),$i%2?'Odd fixture':'Even fixture']);$db->commit();
 $expected=array_reverse($ids);$f=['q'=>$email,'state'=>'all'];
 foreach([1,2,50,250,499,500,999999] as $page){$start=hrtime(true);$r=Q::operations($db,$admin,$f+['page'=>$page]);$times[]=(hrtime(true)-$start)/1e6;$actual=min($page,500);ol($r['total']===10000&&$r['pages']===500&&$r['page']===$actual,'correct archive page');ol(array_map('intval',array_column($r['items'],'id'))===array_slice($expected,($actual-1)*20,20),'stable exact order');}
 ol(Q::operations($db,$admin,['q'=>$email,'state'=>'CHARGED'])['total']===5000,'state filter count');ol(Q::operations($db,$admin,['q'=>"%_\\' OR 1=1 --",'state'=>'all'])['total']===0,'literal search');
 $r=Q::audit($db,$admin,$ids[0],['audit_page'=>500]);ol($r['total']===10000&&count($r['items'])===20,'large audit last page');ol(Q::audit($db,$admin,$ids[0],['audit_q'=>'Odd fixture'])['total']===5000,'large audit reason filter');ol(Q::audit($db,$admin,$ids[1],[])['total']===0,'cross-operation audit isolated');
 $db->prepare('UPDATE platform_administrators SET enabled=0 WHERE id=?')->execute([$admin]);try{Q::operations($db,$admin,$f);throw new LogicException('disabled actor allowed');}catch(RuntimeException $e){ol($e->getMessage()==='FORBIDDEN','disabled actor denied');}
 sort($times);$report=['status'=>'PASS','assertions'=>$n,'operation_fixture_rows'=>10000,'audit_fixture_rows'=>10000,'query_samples'=>count($times),'query_max_ms'=>round(max($times),3),'query_median_ms'=>round($times[intdiv(count($times),2)],3),'scope'=>'Synthetic read-model archive only; no real payments, ledger conservation, million-row scale or production SLO acceptance.'];
 $out=getenv('AIVISIORY_GRAPH_OUT');if($out){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file($out.'/receipt.json')||is_file($out.'/operator-load.json'))throw new RuntimeException('INVALID_OUTPUT');file_put_contents($out.'/operator-load.json',json_encode($report,JSON_PRETTY_PRINT)."\n");}echo json_encode($report)."\n";
}finally{
 if($db->inTransaction())$db->rollBack();if($admin)$db->prepare('DELETE FROM operator_wallet_actions WHERE admin_id=?')->execute([$admin]);if($w){$db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$w]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$w]);}if($u)$db->prepare('DELETE FROM users WHERE id=?')->execute([$u]);if($admin)$db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);
}
