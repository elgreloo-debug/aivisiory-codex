<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Platform/OperationsReadModel.php';
require_once __DIR__.'/../../src/Finance/OperatorWalletQuery.php';
use AIVisiory\Platform\{OperationsReadModel as Ops,ArchivePage};
use AIVisiory\Finance\OperatorWalletQuery as Wallet;
// Capture the exact prepared list query, including the filters and refund subquery.
final class ArchivePlanStatement extends PDOStatement {
 public static array $last=[];
 protected function __construct(){}
 public function execute(?array $params=null):bool{
  if(str_contains($this->queryString,' AS refunded_cents')&&str_contains($this->queryString,'o.id,o.state,o.charged_cents')&&str_starts_with($this->queryString,'SELECT '))
   self::$last=[$this->queryString,$params];
  return parent::execute($params);
 }
}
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
 // Keep real ledger cardinality in EXPLAIN. A charge is not a refund.
 $db->exec("INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents)
   SELECT wallet_id,id,CONCAT('$tag-charge-',id),'CHARGE',-125,0 FROM billable_operations WHERE wallet_id=$wallet");
 $db->exec("INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents)
   VALUES($wallet,$min,'$tag-r1','REFUND',40,0),($wallet,$min,'$tag-r2','REFUND',35,0),($wallet,$max,'$tag-r3','REFUND',125,0)");
 $plans=[];
 foreach([
  'tenant'=>"SELECT id,user_id,method,event_type,created_at FROM login_events FORCE INDEX (idx_login_tenant_cursor) WHERE tenant_id=$tenant ORDER BY id DESC LIMIT 51",
  'ticket_stable'=>ArchivePage::TICKET_BY_ID.' ORDER BY t.id DESC LIMIT 101',
  'tickets'=>ArchivePage::TICKET_QUEUE.' ORDER BY t.status,t.updated_at DESC,t.id DESC LIMIT 101',
  'decisions'=>"SELECT id FROM operator_wallet_actions FORCE INDEX(idx_operator_operation) WHERE operation_id=$min ORDER BY id DESC LIMIT 20",
  'audit'=>'SELECT id,event FROM platform_admin_audit ORDER BY occurred_at DESC,id DESC LIMIT 101'
 ] as $key=>$sql){
  $plans[$key]=array_map(static fn($r)=>[$r['table'],$r['key'],$r['Extra']],$db->query('EXPLAIN '.$sql)->fetchAll(PDO::FETCH_ASSOC));
 }
 checkPage($plans['tenant'][0][1]==='idx_login_tenant_cursor'&&!str_contains((string)$plans['tenant'][0][2],'filesort'),'tenant ordered index');
 if($n===100000)checkPage($plans['tickets'][0][1]==='idx_ticket_priority_time'&&!str_contains((string)$plans['tickets'][0][2],'filesort'),'queue ordered index');
 checkPage($plans['ticket_stable'][0][1]==='PRIMARY'&&!str_contains((string)$plans['ticket_stable'][0][2],'filesort'),'ticket ID order');
 $stable=new ArchivePage(['order'=>'stable','q'=>$tag],true);
 $stableRows=ArchivePage::tickets($db,$stable);
 checkPage($stableRows[0]['subject']===$tag.'-'.$n&&count($stableRows)===100,'stable ticket list');
 $boundary=(string)$stableRows[99]['id'];
 $nextStable=new ArchivePage(['order'=>'stable','q'=>$tag,'next'=>json_encode([$boundary]),'page'=>2],true);
 $nextRows=ArchivePage::tickets($db,$nextStable);
 checkPage(count($nextRows)===100&&$nextRows[0]['subject']===$tag.'-'.($n-100),'stable ticket continuation');
 checkPage($plans['decisions'][0][1]==='idx_operator_operation','audit scope index');
 $db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[ArchivePlanStatement::class]);
 foreach(['asc','desc'] as $order){
  ArchivePlanStatement::$last=[];
  Wallet::operations($db,$admin,['state'=>'all','q'=>$email,'order'=>$order]);
  [$statement,$params]=ArchivePlanStatement::$last;
  $explain=$db->prepare('EXPLAIN '.$statement);
  $explain->execute($params);
  $plans['refunds_'.$order]=array_map(static fn($r)=>[$r['table'],$r['key'],$r['Extra']],$explain->fetchAll(PDO::FETCH_ASSOC));
 }
 $db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[PDOStatement::class]);
 echo json_encode($plans).PHP_EOL;
 foreach(['refunds_asc','refunds_desc'] as $name){
  $plan=$plans[$name];
  checkPage($plan[0][0]==='o'&&$plan[0][1]==='PRIMARY','refund traversal '.$name);
  checkPage(array_column($plan,1,0)['l']==='fk_ledger_operation','ledger operation lookup '.$name);
  foreach($plan as $step)checkPage(!preg_match('/filesort|temporary/i',(string)$step[2]),'refund sort '.$name);
 }
 foreach(['users','projects','services','costs','billing','jobs','security','audit','reports'] as $view){
  foreach([[],['order'=>'asc','q'=>$tag]] as $options){
   foreach(Ops::load($db,$view,$options) as $section)checkPage(count($section['rows'])<=100,'page bound '.$view);
  }
 }
 $bill=Ops::load($db,'billing',['q'=>(string)$wallet])[0];
 $matches=array_values(array_filter($bill['rows'],static fn($row)=>(int)$row['wallet_id']===$wallet));
 checkPage(count($matches)===1,'single wallet summary');
 $totals=$matches[0];
 checkPage((int)$totals['operation_count']===$n,'wallet operation count after refunds');
 checkPage((int)$totals['charged_cents']===$n*125,'gross amount unaffected by credit count');
 checkPage((int)$totals['refunded_cents']===200,'wallet credit total');
 checkPage((int)$totals['net_charged_cents']===$n*125-200,'net charge total');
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
    $refund=$number===1?75:($number===$n?125:0);
    checkPage((int)$ops['items'][$i]['refunded_cents']===$refund,'partial, full and unrelated refunds');
    checkPage((int)$ops['items'][$i]['id']===(int)$min+$number-1,'operation sequence');
   }
  }
 }
 foreach([(int)$min=>75,(int)$min+1=>0,(int)$max=>125] as $id=>$amount){
  $detail=Wallet::detail($db,$admin,$id);
  checkPage((int)$detail['refunded_cents']===$amount&&(int)$detail['user_id']===$u,'detail refund mismatch');
 }
 checkPage(Wallet::detail($db,$admin,PHP_INT_MAX)===null,'absent operation');
 $db->exec('SAVEPOINT disabled_admin');
 $db->exec("UPDATE platform_administrators SET enabled=0 WHERE id=$admin");
 try{
  Wallet::detail($db,$admin,(int)$min);
  throw new LogicException('disabled operator read financial detail');
 }catch(RuntimeException $e){checkPage($e->getMessage()==='FORBIDDEN','disabled operator refusal');}
 $db->exec('ROLLBACK TO SAVEPOINT disabled_admin');
 $db->exec('SAVEPOINT status_change');
 $base=['q'=>$email,'order'=>'desc','state'=>'CHARGED'];
 $top=Wallet::operations($db,$admin,$base);
 $db->exec("UPDATE billable_operations SET state='REVIEW_REQUIRED' WHERE id=$max AND wallet_id=$wallet");
 $current=Wallet::operations($db,$admin,$base+['through'=>$top['through']]);
 checkPage($current['total']===$n-1&&(int)$current['items'][0]['id']===(int)$max-1,'current state on reload');
 $review=Wallet::operations($db,$admin,['q'=>$email,'state'=>'REVIEW_REQUIRED']);
 checkPage($review['total']===1&&(int)$review['items'][0]['id']===(int)$max,'review state transition');
 checkPage((int)$review['items'][0]['refunded_cents']===125,'unchanged refund after status transition');
 $db->exec('ROLLBACK TO SAVEPOINT status_change');
 checkPage(Wallet::operations($db,$admin,$base)===$top,'restored state and ledger');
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
 // Two differently sized sections share navigation. Only the longer section
 // should have results on the final page, even when the shorter one is empty.
 $db->exec("SET SESSION timestamp=UNIX_TIMESTAMP('2024-03-29 12:00:00')");
 $db->exec("INSERT INTO provider_catalog(provider_key,display_name,unit_name)
   SELECT CONCAT('$tag-',n),CONCAT('$tag-',LPAD(n,3,'0')),'units' FROM seq_archive WHERE n<=205");
 $db->exec("INSERT INTO platform_service_price_drafts(service_id,cost_micro_usd,price_micro_usd,target_margin_bps,updated_by)
   SELECT CONCAT('$tag-',LPAD(n,3,'0')),10,20,5000,$admin FROM seq_archive WHERE n<=121");
 $provider=(int)$db->query("SELECT id FROM provider_catalog WHERE provider_key='$tag-1'")->fetchColumn();
 $db->exec("INSERT INTO provider_usage_daily(provider_id,usage_day,consumed_units,source_label) VALUES
   ($provider,CURRENT_DATE-INTERVAL 30 DAY,100,'outside'),
   ($provider,CURRENT_DATE-INTERVAL 29 DAY,7,'first'),
   ($provider,CURRENT_DATE,5,'last'),
   ($provider,CURRENT_DATE+INTERVAL 1 DAY,1000,'future')");
 $today=$db->query('SELECT CURRENT_DATE')->fetchColumn();
 foreach(['asc','desc'] as $order){
  $view=new ArchivePage(['q'=>$tag,'order'=>$order]);
  $seen=[[],[]];
  for($i=0;$i<3;$i++){
   $sections=Ops::load($db,'costs',$view);
   checkPage($view->more===($i<2),'costs continuation');
   foreach(['provider','service_id'] as $index=>$field){
    $expected=($index===0?[100,100,5]:[100,21,0])[$i];
    checkPage(count($sections[$index]['rows'])===$expected,'combined section size');
    array_push($seen[$index],...array_column($sections[$index]['rows'],$field));
   }
   if($i===0&&$order==='asc'){
    $usage=$sections[0]['rows'][0];
    checkPage((float)$usage['units_30d']===12.0,'thirty days inclusive of today');
    checkPage($usage['last_reported_day']===$today,'ignore future reports');
   }
   if($i<2)$view=$follow($view,'next');
  }
  foreach([205,121] as $index=>$total){
   $ids=array_map(static fn($i)=>sprintf('%s-%03d',$tag,$i),range(1,$total));
   checkPage($seen[$index]===($order==='asc'?$ids:array_reverse($ids)),'combined order');
  }
  $previous=Ops::load($db,'costs',$follow($view,'prev'));
  checkPage(array_column($previous[1]['rows'],'service_id')===array_slice($seen[1],100,21),'combined reverse');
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
