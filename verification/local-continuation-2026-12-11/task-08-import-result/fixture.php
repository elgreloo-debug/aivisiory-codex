<?php
declare(strict_types=1);
ob_start();
require_once getcwd().'/tests/support/LargeDatasetFixture.php';
require_once getcwd().'/src/Security.php';
require_once getcwd().'/src/ServiceWorkbench/BatchImport.php';
use AIVisiory\ServiceWorkbench\BatchImport;
$fixture=new LargeDatasetFixture();
$db=$fixture->db;
$tenant=$fixture->tenant;
$user=$fixture->user;
$project=$fixture->projects[0];
$ids=[];
try {
  foreach(['en','ru','ua'] as $lang){
   $meta=['start'=>'2026-10-01','end'=>'2026-10-02'];
   $batch=BatchImport::create($db,$tenant,$user,$project,'gsc',$meta,bin2hex(random_bytes(16)),$lang);
   BatchImport::append($db,$tenant,$user,$project,$batch['id'],0,['rows'=>[['date'=>'2026-10-01','query'=>'guide','url'=>'https://example.org/guide','clicks'=>2,'impressions'=>10,'position'=>4]]]);
   $batch=BatchImport::finish($db,$tenant,$user,$project,$batch['id'],1,1);
   $ids[$lang]=$batch['report_id'];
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
   echo json_encode(['base'=>'http://'.$address,'sid'=>$sid,'project'=>$project,'reports'=>$ids],JSON_THROW_ON_ERROR)."\n";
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
$db->prepare('DELETE FROM service_import_sessions WHERE project_id=?')->execute([$project]);
foreach (['offline_analysis_job_results', 'offline_analysis_job_inputs', 'offline_analysis_job_large_inputs', 'offline_analysis_jobs', 'service_runs'] as $table) {
        $db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$project, $user]);
    }
    $fixture->cleanup();
}
