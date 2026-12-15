<?php
declare(strict_types=1);
ob_start();
require_once getcwd().'/tests/support/LargeDatasetFixture.php';
require_once getcwd().'/src/Security.php';
require_once getcwd().'/src/ServiceWorkbench/Store.php';
$fixture=new LargeDatasetFixture();
$db=$fixture->db;
$tenant=$fixture->tenant;
$user=$fixture->user;
$project=$fixture->projects[0];
try {
  $url='https://large.example/history-fixture';
  $digest=hash('sha256',$url,true);
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,$digest]);
  $urlId=(int)$db->lastInsertId();
  $ids=[];
  $net=$db->prepare("INSERT INTO network_analysis_runs(tenant_id,project_id,url_id,user_id,request_key,input_sha256,state,source,analyzer_version,issues,report_json) VALUES(?,?,?,?,?,?,'COMPLETE','CONTROLLED_HTTP_TEST','fixture',0,'{}')");
  $set=$db->prepare("INSERT INTO page_set_reports(tenant_id,project_id,user_id,request_key,input_sha256,scope_sha256,source,analyzer_version,issues,report_json) VALUES(?,?,?,?,?,?,'USER_SUPPLIED_PAGE_SET','fixture',0,'{}')");
  for($i=0;$i<21;$i++){
   $net->execute([$tenant,$project,$urlId,$user,bin2hex(random_bytes(16)),$digest]);
   $ids['network'][]=$db->lastInsertId();
   $set->execute([$tenant,$project,$user,bin2hex(random_bytes(16)),$digest,$digest]);
   $ids['set'][]=$db->lastInsertId();
  }
  ini_set('session.use_cookies','0');
  session_cache_limiter('');
  session_start(\AIVisiory\Security\Security::sessionOptions(false));
  $sid=session_id();
  $_SESSION=['tenant_id'=>$tenant,'user_id'=>$user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
  session_write_close();
  $socket=stream_socket_server('tcp://127.0.0.1:0');
  $address=stream_socket_get_name($socket,false);
  fclose($socket);
  $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',__DIR__.'/logs/http-server.log','a'],2=>['file',__DIR__.'/logs/http-server.log','a']],$pipes);
  try{
   echo json_encode(['base'=>'http://'.$address,'sid'=>$sid,'project'=>$project,'reports'=>$ids,'tenant'=>$tenant,'user'=>$user],JSON_THROW_ON_ERROR)."\n";
   ob_end_flush();
   flush();
   fgets(STDIN);
  }finally{
   proc_terminate($server);
   proc_close($server);
   session_start();
   $_SESSION=[];
   session_destroy();
  }
} finally {
foreach (['network_analysis_runs','page_set_reports'] as $table) $db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);
$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);
foreach (['offline_analysis_job_results', 'offline_analysis_job_inputs', 'offline_analysis_job_large_inputs', 'offline_analysis_jobs', 'service_runs'] as $table) {
        $db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$project, $user]);
    }
    $fixture->cleanup();
}
