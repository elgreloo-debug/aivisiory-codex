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
  $ids=[];
  for($i=0;$i<21;$i++){
   $saved=\AIVisiory\ServiceWorkbench\Store::save($db,$tenant,$user,$project,'decline_detection',[],bin2hex(random_bytes(16)));
   $ids[]=$saved['report_id'];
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
foreach (['offline_analysis_job_results', 'offline_analysis_job_inputs', 'offline_analysis_job_large_inputs', 'offline_analysis_jobs', 'service_runs'] as $table) {
        $db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$project, $user]);
    }
    $fixture->cleanup();
}
