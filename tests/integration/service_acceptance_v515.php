<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,Pdf};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
// Measure only the marginal API calls of local processing, never the purchase of source data.
$isolated=in_array('--offline-cost', $argv,true);
if($isolated){
 if(!in_array('--json',$argv,true)||in_array('--visual',$argv,true)||ini_get('allow_url_fopen'))exit(77);
 foreach(['curl_init','curl_exec','curl_multi_init','fsockopen','pfsockopen','stream_socket_client',
          'socket_create','exec','system','passthru','popen','shell_exec','proc_open'] as $fn)
  if(function_exists($fn))exit(77);
}
$db=\AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));$t=$u=$p=0;$rows=[];
function assertService515(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
use AIVisiory\Finance\{QuoteConfirmation,WalletReservationRepository as Wallet};
foreach(['WalletReservationRepository','QuoteConfirmation'] as $module)
 require_once __DIR__.'/../../src/Finance/'.$module.'.php';

// These supplied samples report facts or a clean check. Verify the values
// independently so an empty recommendations list cannot hide a broken result.
function verifyFindings515(string $id,array $result):void{
 $expected=[
  'technical_seo'=>['checks'=>9,'issues'=>0], 'geo_readiness'=>['checks'=>6,'issues'=>0],
  'schema'=>['checks'=>50,'issues'=>0], 'internal_links'=>['checks'=>7,'issues'=>0],
  'indexability'=>['checks'=>2,'issues'=>0], 'robots_sitemap'=>['checks'=>1,'issues'=>0],
  'keyword_recommendations'=>['clusters'=>1,'keywords'=>2],
  'gsc_queries'=>['clicks'=>3,'impressions'=>150,'ctr'=>0.02],
  'gsc'=>['clicks'=>3,'impressions'=>150,'ctr'=>0.02],
  'rank_tracking'=>['ranked_urls'=>1,'observations'=>1],
  'ai_mentions'=>['entity_matches'=>1,'responses_with_citations'=>1],
  'backlinks'=>['referring_domains'=>1,'follow_links'=>1],
  'ga4'=>['sessions'=>100,'converted_sessions'=>2,'conversions'=>3,'revenue_cents'=>12000],
  'growth_opportunities'=>['keyword_count'=>2,'points_checked'=>2],
  'post_fix_impact'=>['ga4.sessions.absolute_change'=>10,'ga4.sessions.percent_change'=>100],
  'history'=>['records'=>1],'reports'=>['exported_reports'=>1]
 ];
 if(!isset($expected[$id])){
  assertService515(!empty($result['recommendations']),$id.' lost evidence-backed advice');
  return;
 }
 foreach($expected[$id] as $path=>$value){
  $actual=$result['metrics'];
  foreach(explode('.',$path) as $part)$actual=$actual[$part]??null;
  assertService515($actual===$value,$id.' metric '.$path);
 }
 assertService515(!in_array('ISSUE',array_column($result['checks'],'status'),true)
  &&$result['recommendations']===[],$id.' unexpected findings');
}

// Optional Poppler checks, without retaining client documents or invoking a shell.
function render515(string $pdf,string $id,string $lang):int{
 $file=tmpfile();
 if(!$file||fwrite($file,$pdf)!==strlen($pdf))throw new RuntimeException('PDF_TEMPFILE');
 try{
  $run=static function(array $args)use($file):string{
   $args[]=stream_get_meta_data($file)['uri'];
   $process=proc_open($args,[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>STDERR],$pipes);
   if(!is_resource($process))throw new RuntimeException('POPPLER_UNAVAILABLE');
   $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
   if(proc_close($process)!==0||!is_string($out))throw new RuntimeException('PDF_TOOL_FAILURE');
   return $out;
  };
  $heading=['ru'=>'Отчёт сервиса','uk'=>'Звіт сервісу','en'=>'Service report'][$lang];
  $tree=$run(['pdfinfo','-struct-text']);
  assertService515(str_contains($tree,'H1 (block)')&&str_contains($tree,$heading)
   &&!str_contains($tree,"\u{FFFD}"),$id.' '.$lang.' tags or text');
  $images=$run(['pdftoppm','-scale-to','420','-gray']);
  $offset=$pages=0;
  while($offset<strlen($images)){
   if(!preg_match('/\GP5\s+(\d+)\s+(\d+)\s+255\s/',$images,$m,0,$offset))
    throw new RuntimeException('BAD_RASTER');
   $offset+=strlen($m[0]);$w=(int)$m[1];$h=(int)$m[2];
   $pixels=substr($images,$offset,$w*$h);$offset+=$w*$h;$pages++;
   assertService515(strlen($pixels)===$w*$h&&$h===420&&$w>250,$id.' raster size');
   $ink=0;
   for($y=0;$y<$h;$y++){
    $line=substr($pixels,$y*$w,$w);
    $white=substr_count($line,"\xff");$ink+=$w-$white;
    if($white!==$w)assertService515($y>1&&$y<$h-2&&substr($line,0,2)==="\xff\xff"
     &&substr($line,-2)==="\xff\xff",$id.' '.$lang.' ink at page edge');
   }
   assertService515($ink>50,$id.' blank page');
  }
  assertService515($pages>0,$id.' missing pages');
  return $pages;
 }finally{fclose($file);}
}

// Test money in a transaction which is always rolled back. A partial report
// must never become authorization for charging a real user's wallet.
function rehearsal515(PDO $db,int $t,int $u,int $p,int $urlId,string $id,array $data):void{
 $secret=random_bytes(32);
 $key=bin2hex(random_bytes(16));
 $job=hash('sha256',json_encode([$t,$u,$p,$urlId,$id,$key,$data],JSON_THROW_ON_ERROR));
 $quote=['service_id'=>$id,'currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS',
  'billing_model'=>'FIXED_PRICE','client_price_cents'=>15,'simulation'=>true];
 $now=time();
 $token=QuoteConfirmation::issue($u,$p,$job,$quote,$now+60,$secret);
 foreach([[$job,$now+60],[str_repeat('0',64),$now]] as [$candidate,$at]){
  try{QuoteConfirmation::verify($token,$u,$p,$candidate,$quote,$at,$secret);throw new LogicException('Bad consent accepted');}
  catch(DomainException $e){assertService515($e->getMessage()==='CONFIRMATION_MISMATCH_OR_EXPIRED','Unexpected consent refusal');}
 }
 QuoteConfirmation::verify($token,$u,$p,$job,$quote,$now,$secret);
 $db->beginTransaction();
 try{
  $db->prepare('INSERT INTO wallet_accounts(user_id,available_cents) VALUES(?,1000)')->execute([$u]);
  $wid=(int)$db->lastInsertId();
  $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference)
   VALUES(?,?,'TOPUP',1000,0,?)")->execute([$wid,'topup:'.$wid,'fixture-'.$key]);
  $balance=static function()use($db,$wid):array{
   $q=$db->prepare('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id=?');
   $q->execute([$wid]);return array_map('intval',$q->fetch(PDO::FETCH_NUM));
  };
  $db->exec('SAVEPOINT before_run');
  foreach([true,false] as $fail){
   $op=Wallet::reserveWithinTransaction($db,$u,$id,$job,15,$quote)['operation_id'];
   assertService515($balance()===[985,15],$id.' hold');
   Wallet::startWithinTransaction($db,$u,$op);
   $saved=Store::saveWithinTransaction($db,$t,$u,$p,$id,$data,$key,'en',[], $urlId);
   $report=Store::get($db,$t,$u,$p,$saved['report_id']);
   assertService515(!$saved['replayed']&&$report['result']['service']===$id&&
    (int)$report['url_id']===$urlId&&$report['result']['billing_status']==='NOT_BILLABLE',$id.' simulation binding');
   if($fail){
    $db->exec('ROLLBACK TO SAVEPOINT before_run');
    assertService515($balance()===[1000,0],$id.' rollback');
    continue;
   }
   $settled=Wallet::settleWithinTransaction($db,$u,$op,15);
   $retry=Wallet::reserveWithinTransaction($db,$u,$id,$job,15,$quote);
   $again=Wallet::settleWithinTransaction($db,$u,$op,15);
   assertService515(!$settled['replayed']&&$retry['replayed']&&$retry['operation_id']===$op&&
    $again['replayed']&&$balance()===[985,0],$id.' duplicate settlement');
  }
 }finally{if($db->inTransaction())$db->rollBack();}
}

if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO service acceptance '.$tag]);$t=(int)$db->lastInsertId();$db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['demo-acceptance-'.$tag.'@example.invalid']);$u=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);
 $url='https://example.org/page';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();$fixture=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true)['inputs'];
 $baseline=Store::save($db,$t,$u,$p,'page_seo',$fixture['page_seo'],bin2hex(random_bytes(16)),'en',$urlId)['report_id'];
 foreach(json_decode(file_get_contents(__DIR__.'/../../config/services.json'),true) as $service){
  $id=$service['id'];$data=$fixture[$id];if(in_array($id,['reports','seo_copilot','fix_verification'],true))$data['report_id']=$baseline;
  rehearsal515($db,$t,$u,$p,$urlId,$id,$data);
  $key=bin2hex(random_bytes(16));$saved=Store::save($db,$t,$u,$p,$id,$data,$key,'en',$urlId);$rid=$saved['report_id'];$stored=Store::get($db,$t,$u,$p,$rid);
  assertService515($stored['result']['service']===$id&&$stored['result']['status']==='PARTIAL',$id.' success/persistence');
  assertService515(Store::save($db,$t,$u,$p,$id,$data,$key,'en',$urlId)['replayed'],$id.' replay');
  $recheck=Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$urlId)['report_id'];$again=Store::get($db,$t,$u,$p,$recheck);
  assertService515($recheck!==$rid&&($id==='history'?$again['result']['metrics']['records']===min(20,$stored['result']['metrics']['records']+1):$again['result']['metrics']==$stored['result']['metrics']),$id.' stable recheck metrics');
  verifyFindings515($id,$stored['result']);
  assertService515((int)$stored['url_id']===$urlId&&$stored['page_url']===$url,$id.' selected page');
  try{Store::save($db,$t,$u,$p,$id,$data,$key,'ru',$urlId);throw new LogicException('Changed input replayed');}
  catch(DomainException $e){assertService515($e->getMessage()==='IDEMPOTENCY_CONFLICT',$id.' replay conflict');}
  foreach($stored['result']['recommendations'] as $r)assertService515(isset($r['evidence'],$r['verification_method'],$r['recommendation_id'])&&$r['project_id']===$p,$id.' recommendations');
  $rendered=[];$pdfs=[];foreach(['en','ru','uk'] as $lang){$pdf=Pdf::render($stored,$lang);assertService515(str_starts_with($pdf,'%PDF-1.4')&&str_ends_with($pdf,"%%EOF\n")&&str_contains($pdf,'/ToUnicode')&&strlen($pdf)>10000,$id.' PDF '.$lang);$pdfs[$lang]=strlen($pdf);
   if(in_array('--visual',$argv,true))$rendered[$lang]=render515($pdf,$id,$lang);
  }
  $empty=Store::save($db,$t,$u,$p,$id,[],bin2hex(random_bytes(16)),'en',$urlId)['report_id'];$er=Store::get($db,$t,$u,$p,$empty)['result'];assertService515($id==='history'||in_array($er['status'],['NEEDS_DATA','NEEDS_CONNECTION'],true),$id.' empty state');
  try{Store::save($db,$t,$u,$p,$id,['access_token'=>'DEMO_BLOCKED'],bin2hex(random_bytes(16)),'en',$urlId);throw new LogicException('secret accepted');}catch(InvalidArgumentException $e){}
  $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  try{Store::get($db,$t,$u,$p,$rid);throw new LogicException('revoked access accepted');}catch(RuntimeException $e){assertService515($e->getMessage()==='FORBIDDEN',$id.' ACL failure');}
  $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  $rows[]=['service'=>$id,'wallet_rehearsal'=>'PASS_ROLLED_BACK','finding_control'=>$stored['result']['recommendations']?'EVIDENCE_CHECKED':'EXPECTED_NO_ISSUE','fixture_sha256'=>hash('sha256',json_encode($data)),'valid_and_persisted'=>'PASS','idempotency'=>'PASS','repeat_analysis'=>'PASS','empty_state'=>$er['status'],'recommendations_checked'=>count($stored['result']['recommendations']),'invalid_secret_input'=>'REJECTED','revoked_access'=>'DENIED','rendered_pages'=>$rendered,'localized_pdf_bytes'=>$pdfs,'coverage'=>'BOUNDED_LOCAL_FIXTURE; all provider/semantic branches NOT certified'];
  if($isolated)$rows[array_key_last($rows)]['local_processing']=[
   'scope'=>'OFFLINE_FIXTURE_ONLY','additional_provider_micro_usd'=>0,
   'source_acquisition_micro_usd'=>null,'billable'=>false];
  // Keep rate-limit behavior intact; dispose each isolated case, retaining the shared baseline.
  $db->prepare('DELETE FROM service_alerts WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM service_monitor_rules WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM service_runs WHERE id IN (?,?,?)')->execute([$rid,$recheck,$empty]);
 }
 // Keep historical review fixtures immutable. The caller owns new evidence files.
 if(count($rows)!==35||count(array_unique(array_column($rows,'service')))!==35)
  throw new RuntimeException('SERVICE_INVENTORY_MISMATCH');
 if(in_array('--json',$argv,true)){
  echo json_encode(['scope'=>'35 individual local integration cases; provider functionality remains unaccepted',
   'services'=>$rows],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
 }else echo 'PASS '.count($rows)." individual bounded service cases\n";
}finally{
 if($p){foreach(['service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$p]);}if($t)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$t]);if($u)$db->prepare('DELETE FROM users WHERE id=?')->execute([$u]);if($t)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);
}
