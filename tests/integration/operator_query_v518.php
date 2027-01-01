<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Finance/OperatorWalletQuery.php';
use AIVisiory\Finance\OperatorWalletQuery as Q;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$rows=$argv[1]??'115';
if(!in_array($rows,['115','1015'],true))throw new InvalidArgumentException('BOUNDED_ARCHIVE_ROWS');
$rows=(int)$rows;$pages=intdiv($rows+19,20);
$db=\AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));$u=$w=$admin=0;$ops=[];$checks=[];
function query518(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
try{
 $email='query-'.$tag.'@example.invalid';$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$email]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD')")->execute([$u]);$w=(int)$db->lastInsertId();$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,'auditor')")->execute(['audit-'.$tag.'@example.invalid','unused','unused']);$admin=(int)$db->lastInsertId();
 // Read-model fixtures only: not ledger transactions or proof of financial conservation.
 for($i=0;$i<$rows;$i++){$db->prepare("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,charged_cents,state) VALUES(?,'DEMO_READ_FIXTURE',?,'{}',125,125,?)")->execute([$w,$tag.'-'.$i,$i%2===0?'CHARGED':'CANCELLED']);$ops[]=(int)$db->lastInsertId();}
 $f=['q'=>$email,'state'=>'all'];$all=[];for($page=1;$page<=$pages;$page++){$r=Q::operations($db,$admin,$f+['page'=>$page]);$all=array_merge($all,array_map('intval',array_column($r['items'],'id')));query518($r['total']===$rows&&$r['pages']===$pages,'operation page '.$page);}
 $expected=array_reverse($ops);query518($all===$expected&&count(array_unique($all))===$rows,'all operations reachable once in stable order');
 $r=Q::operations($db,$admin,$f+['page'=>999999]);query518($r['page']===$pages&&count($r['items'])===$rows-($pages-1)*20,'out of range clamps last page');
 query518(Q::operations($db,$admin,['q'=>$email,'state'=>'CHARGED'])['total']===intdiv($rows+1,2),'charged state count');query518(Q::operations($db,$admin,['q'=>$email,'state'=>'CANCELLED'])['total']===intdiv($rows,2),'cancelled state count');
 query518(Q::operations($db,$admin,['q'=>"%_\\' OR 1=1 --",'state'=>'all'])['total']===0,'SQL metacharacters literal');
 $first=$ops[0];$auditIds=[];
 $addAudit=$db->prepare("INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,amount_cents,reason,result_json) VALUES(?,?,?,'DEMO_READ_FIXTURE',0,?,'{}')");
 for($i=0;$i<$rows;$i++){
  $addAudit->execute([$admin,$first,hash('sha256',$tag.$i),$i%2?'Odd reason':'Even reason']);
  $auditIds[]=(int)$db->lastInsertId();
 }
 $addAudit->execute([$admin,$ops[2],hash('sha256',$tag.'other'),'Odd reason']);
 $otherAudit=(int)$db->lastInsertId();
 query518(array_map('intval',array_column(Q::audit($db,$admin,$ops[2],[])['items'],'id'))===[$otherAudit],'other operation has its own nonempty history');
 $audit=[];
 for($page=1;$page<=$pages;$page++){
  $r=Q::audit($db,$admin,$first,['audit_page'=>$page]);
  $audit=array_merge($audit,array_map('intval',array_column($r['items'],'id')));
 }
 query518($audit===array_reverse($auditIds),'all audit entries reachable once in stable order');
 $index=$db->query("SHOW INDEX FROM operator_wallet_actions WHERE Key_name='idx_operator_operation'")->fetchAll(PDO::FETCH_ASSOC);
 usort($index,static fn(array $a,array $b):int=>(int)$a['Seq_in_index']<=>(int)$b['Seq_in_index']);
 query518(array_column($index,'Column_name')===['operation_id','id'],'audit index supports operation scope and id order');
 query518(Q::audit($db,$admin,$first,['audit_q'=>'Odd reason'])['total']===intdiv($rows,2),'reason filtering');query518(Q::audit($db,$admin,$ops[1],[])['total']===0,'audit isolated to selected operation');
 // Synthetic read-only rows, no wallet actions or charges.
 $db->prepare('UPDATE billable_operations SET charged_cents=1 WHERE id=?')->execute([$ops[17]]);
 $db->prepare('UPDATE operator_wallet_actions SET amount_cents=17 WHERE id=?')->execute([$auditIds[3]]);
 foreach(['asc','desc'] as $dir){
  foreach(['id','state','customer','charged','refunded','remaining'] as $sort){
   $page1=Q::operations($db,$admin,$f+['sort'=>$sort,'order'=>$dir]);
   $page2=Q::operations($db,$admin,$f+['sort'=>$sort,'order'=>$dir,'page'=>2,'through'=>$page1['through']]);
   query518(count(array_unique(array_column([...$page1['items'],...$page2['items']],'id')))===40,'operation pages '.$sort.$dir);
   if($dir==='asc'&&in_array($sort,['charged','remaining'],true))query518((int)$page1['items'][0]['id']===$ops[17],'ascending cents '.$sort);
  }
  foreach(['id','date','actor','reason','action','amount'] as $sort){
   $page1=Q::audit($db,$admin,$first,['audit_sort'=>$sort,'audit_order'=>$dir,'order'=>$dir==='asc'?'desc':'asc']);
   query518(count($page1['items'])===20&&$page1['total']===$rows,'bounded audit '.$sort.$dir);
   if($dir==='desc'&&$sort==='amount')query518((int)$page1['items'][0]['id']===$auditIds[3],'descending amount');
  }
 }
 query518(Q::audit($db,$admin,$first,['audit_q'=>'0,17'])['total']===1,'exact decimal comma amount');
 query518(in_array($ops[17],array_map('intval',array_column(Q::operations($db,$admin,['state'=>'all','q'=>'0.01','order'=>'desc'])['items'],'id')),true),'exact charged amount');
 foreach(['operator','owner','auditor'] as $role){$db->prepare('UPDATE platform_administrators SET role=? WHERE id=?')->execute([$role,$admin]);query518(Q::operations($db,$admin,$f)['total']===$rows,$role.' can read');}
 $db->prepare('UPDATE platform_administrators SET enabled=0 WHERE id=?')->execute([$admin]);try{Q::operations($db,$admin,$f);throw new LogicException('disabled admin allowed');}catch(RuntimeException $e){query518($e->getMessage()==='FORBIDDEN','disabled admin denied');}
 if(!in_array('--no-write',$argv,true))file_put_contents(getenv('GITHUB_ACTIONS')==='true'?getenv('RUNNER_TEMP').'/operator-query.json':__DIR__.'/../../verification/v518/operator-query.json',json_encode(['scope'=>'Isolated read-model fixtures; no real money','operation_rows'=>$rows,'audit_rows'=>$rows,'checks'=>$checks],JSON_PRETTY_PRINT));echo 'PASS '.count($checks)." query integration checks\n";
}finally{if($admin)$db->prepare('DELETE FROM operator_wallet_actions WHERE admin_id=?')->execute([$admin]);if($w){$db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$w]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$w]);}if($u)$db->prepare('DELETE FROM users WHERE id=?')->execute([$u]);if($admin)$db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);}
