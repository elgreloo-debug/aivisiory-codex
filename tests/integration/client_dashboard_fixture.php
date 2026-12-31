<?php
declare(strict_types=1);
// Run from repository root with disposable migrated MySQL, CHROME_BIN and Playwright.
if(PHP_SAPI!=='cli')exit(1);
$server=null;$sid=null;
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
use AIVisiory\Security\Security;
$f=new LargeDatasetFixture();$db=$f->db;$u=$f->user;$t=$f->tenant;
try{
 for($i=3;$i<=55;$i++){
  $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,"site$i.test"]);
  $p=(int)$db->lastInsertId();$f->projects[]=$p;
  $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);
 }
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=?')->execute([$p]);
 $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$f->projects[53]]);
 $p=$f->projects[0];
 $db->prepare("UPDATE tenant_memberships SET role='reader' WHERE tenant_id=? AND user_id=?")->execute([$t,$f->other]);
 $db->prepare('INSERT INTO project_urls (tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,'https://large.example/Проект/Блог',random_bytes(32)]);
 $id=$db->lastInsertId();
 $stmt=$db->prepare("INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,checked_at,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,200,?,4,'{}')");
  for($i=1;$i<=51;$i++){
  $date=(new DateTimeImmutable('2025-12-31 12:00:00'))->modify("+$i days");
  $stmt->execute([$t,$p,$id,$u,$date->format('Y-m-d H:i:s'),$i%2]);
 }
 // Generate a saved HTML report from a local sample. No network call is made.
 require_once 'src/Seo/PageAnalyzer.php';
 require_once 'src/Seo/PageCheckHistory.php';
 $url='https://large.example/saved';
 $db->prepare('INSERT INTO project_urls (tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);
 $urlId=(int)$db->lastInsertId();
 $html='<html><head><title>Example title</title></head><body><img src="/test.png"></body></html>';
 require_once 'src/Seo/PageReportPipeline.php';
 // Legacy report must be exercised without a persisted action plan.
 $sample=AIVisiory\Seo\PageAnalyzer::analyze($html,$url);
 $prior=AIVisiory\Seo\PageAnalyzer::analyze($html,$url,404);
 $old=AIVisiory\Seo\PageCheckHistory::save($db,$t,$p,$urlId,$u,$prior);
 putenv("BASELINE=$old");
 putenv("URLID=$urlId");
 $check=AIVisiory\Seo\PageCheckHistory::save($db,$t,$p,$urlId,$u,$sample);
 $snapshot=$db->prepare('SELECT report_json FROM seo_page_checks WHERE id=? AND tenant_id=?');
 $snapshot->execute([$check,$t]);
 $before=$snapshot->fetchColumn();
 putenv("SAVED_CHECK=$check");
 require_once 'src/ServiceWorkbench/Store.php';
 $payload=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
 foreach([$u,$f->other] as $who){
  $record=AIVisiory\ServiceWorkbench\Store::save($db,$t,$who,$p,'decline_detection',$payload,bin2hex(random_bytes(16)));
  putenv(($who===$u?'REPORT':'FOREIGN').'='.$record['report_id']);
 }
 session_start(Security::sessionOptions(false));$sid=session_id();$_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];session_write_close();
 putenv("SID=$sid");putenv("PROJECT=$p");putenv("OTHER=".$f->projects[1]);putenv("REVOKED=".$f->projects[54]);putenv("ARCHIVED=".$f->projects[53]);
 session_id(bin2hex(random_bytes(16)));
 session_start(Security::sessionOptions(false));
 $reader=session_id();
 $_SESSION=['tenant_id'=>$t,'user_id'=>$f->other,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
 session_write_close();
 putenv("READER=$reader");
 $socket=stream_socket_server('tcp://127.0.0.1:0');
 if(!$socket)throw new RuntimeException('PORT_UNAVAILABLE');
 $address=stream_socket_get_name($socket,false);
 fclose($socket);
 $server=proc_open([PHP_BINARY,'-d','session.save_path='.session_save_path(),'-S',$address,'-t','public','scripts/dev_router.php'],[], $pipes);
 if(!is_resource($server))throw new RuntimeException('SERVER_START_FAILED');
 for($i=0;$i<100;$i++){
  $probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);
  if($probe){fclose($probe);break;}
  usleep(30000);
 }
 if(!$probe)throw new RuntimeException('SERVER_NOT_READY');
 putenv("DASHBOARD_ADDRESS=$address");
 exec('python3 tests/integration/client_dashboard_browser.py',$lines,$exit);
 if ($exit===0) {
  $legacyCheck=$check;
  // The plan compares the most recent two checks. Reproduce the same
  // 404 -> 200 recovery for the full report after testing legacy history.
  AIVisiory\Seo\PageCheckHistory::save($db,$t,$p,$urlId,$u,$prior);
  $sample=AIVisiory\Seo\PageReportPipeline::analyze($html,$url);
  $check=AIVisiory\Seo\PageCheckHistory::save($db,$t,$p,$urlId,$u,$sample);
  putenv("SAVED_CHECK=$check");
  $snapshot->execute([$check,$t]);
  $fullBefore=$snapshot->fetchColumn();
  exec("python3 tests/integration/dashboard_factor_links.py",$lines,$factorExit);
  if($factorExit)throw new RuntimeException("DASHBOARD_FACTOR_LINKS");
  // More than one read batch and one result page. Keep the original dashboard totals intact.
  for ($i=1;$i<=11;$i++) {
   $extraUrl='https://large.example/plan-'.$i.'/';
   $db->prepare('INSERT INTO project_urls (tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
    ->execute([$t,$p,$extraUrl,hash('sha256',$extraUrl,true)]);
   $extraId=(int)$db->lastInsertId();
   $extra=AIVisiory\Seo\PageAnalyzer::analyze($html,$extraUrl,$i===11?404:200);
   AIVisiory\Seo\PageCheckHistory::save($db,$t,$p,$extraId,$u,$extra);
   if($i===2){
    require_once 'src/Seo/ProjectPlan.php';
    $plan=AIVisiory\Seo\StoredActionPlan::prepare($extra);
    $repo=new AIVisiory\Seo\ActionProgressRepository($db);
    $repo->save($t,$p,$extraId,$u,$plan,'h1','DONE');
    $db->prepare("UPDATE seo_action_progress SET updated_at='2020-01-01 00:00:00'
        WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? AND finding_id='h1'")
       ->execute([$t,$p,$u,$extraId]);
    AIVisiory\Seo\PageCheckHistory::save($db,$t,$p,$extraId,$u,$extra);
   }
  }
  require_once 'src/Dashboard/RecentReports.php';
  // A full 349-factor JSON can be larger than the default MySQL sort buffer.
  foreach(['newest','oldest','most_issues','fewest_issues','url','url_desc','score','low_score','passed','progress','done'] as $sort) {
   $recent=AIVisiory\Dashboard\RecentReports::pageForProject($db,$t,$u,$p,1,100,'','all','','',$sort);
   $byCheck=array_column($recent['rows'],null,'check_id');
   if(count($byCheck)!==$recent['total']||!isset($byCheck[$check]['check_score'])||
      abs((float)$byCheck[$check]['check_score']-100*$sample['passed']/count($sample['checks']))>0.01)
       throw new RuntimeException('RECENT_SCORE_'.$sort);
  }
  $lines[]='PASS full report in all 11 dashboard sort orders';
  exec('python3 tests/integration/client_directory_browser.py',$lines,$exit);
  if(!$exit)exec('python3 tests/integration/project_plan_browser.py',$lines,$exit);
 }
 if(isset($legacyCheck)){
  $snapshot->execute([$check,$t]);
  if(!$fullBefore||$fullBefore!==$snapshot->fetchColumn())throw new RuntimeException('FULL_REPORT_CHANGED');
 }
 $snapshot->execute([$legacyCheck??$check,$t]);
 if(!$before||$before!==$snapshot->fetchColumn())throw new RuntimeException('REPORT_CHANGED');
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 foreach([$sid,$reader??null] as $session){
  if(!$session)continue;
  session_id($session);
  session_start(Security::sessionOptions(false));
  session_destroy();
 }
 foreach(['seo_action_progress','service_runs','seo_page_checks','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
 $f->cleanup();
}
echo implode(PHP_EOL,$lines).PHP_EOL;
exit($exit);
