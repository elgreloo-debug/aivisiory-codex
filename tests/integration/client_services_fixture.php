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
 for($i=1;$i<=25;$i++){
  $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,sprintf('shop%02d.test',$i)]);
  $id=(int)$db->lastInsertId();$f->projects[]=$id;
  $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$id,$u]);
 }
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=?')->execute([$id]);
 $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$f->projects[25]]);
 $p=$f->projects[0];
 require_once 'src/ServiceWorkbench/Store.php';
 $payload=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
 $update=$db->prepare("UPDATE service_runs SET created_at=?,issues=?,state=? WHERE tenant_id=? AND id=?");
 $ids=[];
 for($i=1;$i<=13;$i++){
  $who=$i===13?$f->other:$u;
  $id=AIVisiory\ServiceWorkbench\Store::save($db,$t,$who,$p,'decline_detection',$payload,bin2hex(random_bytes(16)))['report_id'];
  $ids[]=$id;
  $date=sprintf('2026-01-%02d ',$i).($i%2?'00:00:00':'23:59:59');
  $update->execute([$date,$i===4?50:$i,$i%2?'PARTIAL':'NEEDS_DATA',$t,$id]);
 }
 $contentProject=$f->projects[2];
 $content=$payload+['content_context'=>['page_url'=>'https://shop01.test/article','metric'=>'clicks','unit'=>'count',
  'timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
 foreach([80,81] as $amount){
  $content['history'][1]['value']=$amount;
  $report=AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$contentProject,'decline_detection',$content,bin2hex(random_bytes(16)));
  putenv('CONTENT_'.$amount.'='.$report['report_id']);
 }
 // Exercise two extra loads past the maximum SQL batch, including a partial final page.
 $longProject=$f->projects[3];$longIds=[];
 for($i=0;$i<31;$i++){
  $longIds[]=AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$longProject,'decline_detection',$payload,bin2hex(random_bytes(16)))['report_id'];
 }
 putenv('LONG_SERVICE_PROJECT='.$longProject);
 putenv('LONG_SERVICE_IDS='.implode(',',$longIds));
 putenv('CONTENT_PROJECT='.$contentProject);
 putenv('SERVICE_IDS='.implode(',',$ids));
 session_start(Security::sessionOptions(false));$sid=session_id();$_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];session_write_close();
 putenv("SID=$sid");putenv("PROJECT=$p");putenv("OTHER=".$f->projects[1]);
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
 exec('python3 tests/integration/client_services_browser.py',$lines,$exit);
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 foreach([$sid,$reader??null] as $session){
  if(!$session)continue;
  session_id($session);
  session_start(Security::sessionOptions(false));
  session_destroy();
 }
 foreach(['service_runs'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
 $f->cleanup();
}
echo implode(PHP_EOL,$lines).PHP_EOL;
exit($exit);
