<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Platform/OperationsReadModel.php';
require_once __DIR__.'/../../src/Finance/OperatorWalletQuery.php';
use AIVisiory\Platform\{OperationsReadModel as Ops,ArchivePage};
use AIVisiory\Finance\OperatorWalletQuery as Wallet;
$n=(int)($argv[1]??205);
if(!in_array($n,[205,20000,100000],true))exit(2);
$f=new LargeDatasetFixture();
$db=$f->db;
$checks=0;
function checkPage(bool $ok,string $name):void{
 global $checks;
 if(!$ok)throw new RuntimeException($name);
 $checks++;
}
try{
 $db->beginTransaction();
 $tag='test'.bin2hex(random_bytes(6));
 $email=$tag.'@example.invalid';
 $db->prepare('UPDATE users SET email=? WHERE id=?')->execute([$email,$f->user]);
 $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused','owner')")->execute([$email]);
 $admin=(int)$db->lastInsertId();
 $db->exec('CREATE TEMPORARY TABLE seq_archive(n INT PRIMARY KEY)');
 $db->exec('INSERT INTO seq_archive VALUES(1)');
 for($i=1;$i<$n;$i*=2){
  $values=[];
  for($j=$i+1;$j<=min($n,$i*2);$j++)$values[]="($j)";
  $db->exec('INSERT INTO seq_archive VALUES'.implode(',',$values));
 }
 $db->exec("INSERT INTO platform_admin_audit(admin_id,event,occurred_at) SELECT $admin,CONCAT('$tag-',n),'2026-01-01' FROM seq_archive ORDER BY n");
 $read=static fn(array $params)=>Ops::load($db,'audit',$params)[0]['rows'];
 $first=$read(['q'=>$tag]);$second=$read(['q'=>$tag,'page'=>'2']);
 checkPage(count($first)===100 && $first[0]['event']==="$tag-$n",'newest tied timestamp');
 checkPage(count($second)===100 && $second[0]['event']===$tag.'-'.($n-100),'second page must advance');
 checkPage(!array_intersect(array_column($first,'event'),array_column($second,'event')),'no duplicate audit rows');
 checkPage($read(['q'=>$tag,'order'=>'asc'])[0]['event']==="$tag-1",'oldest first');
 checkPage(!$read(['q'=>$tag.'%']),'literal wildcard');
 $u=$f->user;$tenant=$f->tenant;
 $db->exec("INSERT INTO support_tickets(tenant_id,user_id,subject,status,updated_at) SELECT $tenant,$u,CONCAT('$tag-',n),IF(n%2,'open','closed'),'2026-01-01' FROM seq_archive ORDER BY n");
 $db->exec("INSERT INTO login_events(tenant_id,user_id,method,event_type) SELECT $tenant,$u,'password','login' FROM seq_archive ORDER BY n");
 $db->exec("INSERT INTO wallet_accounts(user_id,currency) VALUES($u,'USD')");
 $wallet=(int)$db->lastInsertId();
 $db->exec("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,charged_cents,state) SELECT $wallet,'DEMO_READ_FIXTURE',CONCAT('$tag-',n),'{}',125,125,'CHARGED' FROM seq_archive ORDER BY n");
 [$min,$max]=$db->query("SELECT MIN(id),MAX(id) FROM billable_operations WHERE wallet_id=$wallet")->fetch(PDO::FETCH_NUM);
 $db->exec("INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,amount_cents,reason,result_json) SELECT $admin,$min,CONCAT('$tag-',n),'DEMO_READ_FIXTURE',0,CONCAT('$tag-',n),'{}' FROM seq_archive ORDER BY n");
 foreach(['platform_provider_audit','platform_provider_profile_audit'] as $source){
  $db->exec("INSERT INTO $source(provider,admin_id,action,occurred_at) SELECT '$tag',$admin,'SET','2026-01-01' FROM seq_archive");
 }
 $db->exec("INSERT INTO platform_price_draft_audit(service_id,actor_id,new_revision,occurred_at) SELECT '$tag',$admin,n,'2026-01-01' FROM seq_archive");
 $plans=[];
 foreach([
  'tenant'=>"SELECT id,user_id,method,event_type,created_at FROM login_events FORCE INDEX (idx_login_tenant_cursor) WHERE tenant_id=$tenant ORDER BY id DESC LIMIT 51",
  'tickets'=>ArchivePage::TICKET_QUEUE.' ORDER BY t.status,t.updated_at DESC,t.id DESC LIMIT 101',
  'refunds'=>"SELECT o.id FROM billable_operations o JOIN wallet_accounts w ON w.id=o.wallet_id JOIN users u ON u.id=w.user_id WHERE LOCATE('$tag',u.email)>0 ORDER BY o.id DESC LIMIT 20",
  'decisions'=>"SELECT id FROM operator_wallet_actions FORCE INDEX(idx_operator_operation) WHERE operation_id=$min ORDER BY id DESC LIMIT 20",
  'audit'=>'SELECT id,event FROM platform_admin_audit ORDER BY occurred_at DESC,id DESC LIMIT 101'
 ] as $key=>$sql){
  $plans[$key]=array_map(static fn($r)=>[$r['table'],$r['key'],$r['Extra']],$db->query('EXPLAIN '.$sql)->fetchAll(PDO::FETCH_ASSOC));
 }
 checkPage($plans['tenant'][0][1]==='idx_login_tenant_cursor'&&!str_contains((string)$plans['tenant'][0][2],'filesort'),'tenant ordered index');
 if($n===100000)checkPage($plans['tickets'][0][1]==='idx_ticket_priority_time'&&!str_contains((string)$plans['tickets'][0][2],'filesort'),'queue ordered index');
 checkPage($plans['decisions'][0][1]==='idx_operator_operation','audit scope index');
 echo json_encode($plans).PHP_EOL;
 foreach(['users','projects','services','costs','billing','jobs','security','audit','reports'] as $view){
  foreach([[],['order'=>'asc','q'=>$tag]] as $options){
   foreach(Ops::load($db,$view,$options) as $section)checkPage(count($section['rows'])<=100,'page bound '.$view);
  }
 }
 $tickets=static fn(array $params)=>ArchivePage::tickets($db,new ArchivePage($params));
 foreach([1,2,(int)ceil($n/100)] as $page){
  $offset=($page-1)*100;
  $items=$tickets(['q'=>$tag,'page'=>$page,'order'=>'asc']);
  checkPage(count($items)===min(100,$n-$offset),'ticket page size');
  foreach($items as $i=>$item)checkPage($item['subject']===$tag.'-'.($offset+1+$i),'ticket sequence');
  $items=$read(['q'=>$tag,'page'=>$page,'order'=>'desc']);
  foreach($items as $i=>$item)checkPage($item['event']===$tag.'-'.($n-$offset-$i),'event sequence');
 }
 checkPage($tickets(['q'=>$tag,'order'=>'desc'])[0]['subject']==="$tag-$n",'ticket reversed');
 checkPage(!$tickets(['q'=>$tag.'%']),'literal ticket search');
 checkPage($tickets(['q'=>$tag])[0]['status']==='open','priority');
 foreach(['asc','desc'] as $order){
  foreach([1,2,(int)ceil($n/20)] as $page){
   $ops=Wallet::operations($db,$admin,['order'=>$order,'q'=>$email,'page'=>$page,'state'=>'all']);
   $audit=Wallet::audit($db,$admin,$min,['order'=>$order,'audit_q'=>$tag,'audit_page'=>$page]);
   checkPage($ops['total']===$n&&$audit['total']===$n,'wallet search');
   foreach($audit['items'] as $i=>$row){
    $pos=($page-1)*20+$i;
    $number=$order==='asc'?$pos+1:$n-$pos;
    checkPage($row['reason']===$tag.'-'.$number,'decision sequence');
    checkPage((int)$ops['items'][$i]['id']===(int)$min+$number-1,'operation sequence');
   }
  }
 }
 $db->exec('SAVEPOINT append_finance');
 $opsFilter=['q'=>$email,'state'=>'all'];
 $auditFilter=['audit_q'=>$tag];
 $opStart=Wallet::operations($db,$admin,$opsFilter);
 $auditStart=Wallet::audit($db,$admin,$min,$auditFilter);
 $opNext=Wallet::operations($db,$admin,$opsFilter+['page'=>2]);
 $auditNext=Wallet::audit($db,$admin,$min,$auditFilter+['audit_page'=>2]);
 $db->exec("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,charged_cents,state) VALUES($wallet,'DEMO_READ_FIXTURE','$tag-new','{}',125,125,'CHARGED')");
 $db->exec("INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,amount_cents,reason,result_json) VALUES($admin,$min,'$tag-new','DEMO_READ_FIXTURE',0,'$tag-new','{}')");
 checkPage(Wallet::operations($db,$admin,$opsFilter+['page'=>2,'through'=>(string)$opStart['through']])===$opNext,'stable operations');
 checkPage(Wallet::audit($db,$admin,$min,$auditFilter+['audit_page'=>2,'audit_through'=>(string)$auditStart['through']])===$auditNext,'stable audit');
 checkPage(Wallet::operations($db,$admin,$opsFilter)['total']===$n+1,'fresh operations');
 checkPage(Wallet::audit($db,$admin,$min,$auditFilter)['total']===$n+1,'fresh audit');
 foreach([['through'=>[]],['through'=>'1.2'],['audit_through'=>'9223372036854775808'],['audit_through'=>'0']] as $bad){
  try{Wallet::filters($bad);throw new RuntimeException('invalid ceiling accepted');}
  catch(InvalidArgumentException $e){$checks++;}
 }
 $db->exec('ROLLBACK TO SAVEPOINT append_finance');
 // Follow the actual links after a newer row displaces the old first page.
 $follow=static function(ArchivePage $page,string $rel):ArchivePage{
  checkPage((bool)preg_match('~rel="'.$rel.'" href="([^"]+)"~',$page->controls('ru'),$match),'missing '.$rel);
  parse_str(substr(html_entity_decode($match[1]),1),$query);
  return new ArchivePage($query);
 };
 foreach(['audit','support'] as $section){
  $load=static fn(ArchivePage $page)=>$section==='audit'?Ops::load($db,'audit',$page)[0]['rows']:ArchivePage::tickets($db,$page);
  foreach(['default','desc','asc'] as $order){
   $db->exec('SAVEPOINT before_insert');
   $initial=new ArchivePage(['q'=>$tag,'order'=>$order]);
   $before=$load($initial);
   $expected=$load(new ArchivePage(['q'=>$tag,'order'=>$order,'page'=>'2']));
   $date=$order==='asc'?'2025-01-01':'2027-01-01';
   if($section==='audit')$db->exec("INSERT INTO platform_admin_audit(admin_id,event,occurred_at) VALUES($admin,'$tag-new','$date')");
   else $db->exec("INSERT INTO support_tickets(tenant_id,user_id,subject,status,updated_at) VALUES($tenant,$u,'$tag-new','open','$date')");
   $next=$follow($initial,'next');
   checkPage($load($next)===$expected,"$section $order page drift");
   checkPage($load($follow($next,'prev'))===$before,"$section $order backwards drift");
   $last=$follow($next,'next');
   checkPage(count($load($last))===min($n-200,100),'third page size');
   checkPage($load($follow($last,'prev'))===$expected,'reverse middle');
   $db->exec('ROLLBACK TO SAVEPOINT before_insert');
  }
 }
 // Exercise the single-key paths without changing real account records.
 foreach(['user_id','project_id','report_day'] as $key){
  $expr=$key==='report_day'?"DATE_ADD('2000-01-01',INTERVAL n DAY)":'n';
  $load=static fn(ArchivePage $page)=>$page->rows($db,"SELECT $expr AS $key FROM seq_archive WHERE n<=206",[$key],$key);
  $db->exec('SAVEPOINT before_key');
  $db->exec('DELETE FROM seq_archive WHERE n=206');
  $page=new ArchivePage([]);
  $first=$load($page);
  $expected=$load(new ArchivePage(['page'=>2]));
  $db->exec('INSERT INTO seq_archive VALUES(206)');
  $next=$follow($page,'next');
  checkPage($load($next)===$expected,$key.' boundaries');
  checkPage($load($follow($next,'prev'))===$first,$key.' backwards');
  $db->exec('ROLLBACK TO SAVEPOINT before_key');
 }
 try{
  $load(new ArchivePage(['next'=>'["1","2"]']));
  throw new RuntimeException('cursor arity accepted');
 }catch(InvalidArgumentException $e){$checks++;}
 foreach([['prev'=>[]],['next'=>'[]'],['next'=>'[1]'],['next'=>'["x"]','prev'=>'["x"]'],['next'=>'["<script>"]'],['page'=>'-2'],['q'=>[]],['order'=>'unknown'],['q'=>str_repeat('x',201)]] as $bad){
  try{new ArchivePage($bad);throw new RuntimeException('invalid filter accepted');}
  catch(InvalidArgumentException $e){$checks++;}
 }
 checkPage(!str_contains((new ArchivePage(['q'=>'"><script>']))->controls('ua'),'<script>'),'escaped query');
 echo json_encode(['checks'=>$checks,'rows'=>$n]).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();
 $f->cleanup();
}
