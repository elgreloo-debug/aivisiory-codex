<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Services/OfflineJobQueue.php';
use AIVisiory\Security\Security;
use AIVisiory\Services\{OfflineJobQueue as Q,MySqlOfflineJobRepository as R,OfflineJobLifecycle as L};

$f=new LargeDatasetFixture();
$db=$f->db;
$p=$f->projects[0];
$u=$f->user;
$server=$sid=null;
$log=tempnam(sys_get_temp_dir(),'cancel-http-');
$n=0;
function verifyCancel(bool $ok,string $name):void{
 global $n;
 if(!$ok)throw new RuntimeException($name);
 $n++;
}
try{
 session_start(Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];session_write_close();
 if(($argv[1]??'')==='--apache'){
  $port=filter_var(getenv('PUBLIC_TEST_PORT'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1024,'max_range'=>65535]]);
  if(!$port)throw new RuntimeException('LOCAL_TEST_PORT_REQUIRED');
  $address='127.0.0.1:'.$port;
 }else{
  $socket=stream_socket_server('tcp://127.0.0.1:0');if(!$socket)throw new RuntimeException('PORT_UNAVAILABLE');$address=stream_socket_get_name($socket,false);fclose($socket);
  $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_START_FAILED');
 }
 $ready=false;for($i=0;$i<50;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 require_once __DIR__.'/../../src/Services/OfflineJobResultStore.php';
 require_once __DIR__.'/../../src/Services/OfflineJobStop.php';
 $cancel=static function(string $job,int $project,?string $cookie,string $token,int $expected,?string $error=null,string $action='cancel',bool $confirm=false)use($address):void{
  $headers="Content-Type: application/json\r\nConnection: close\r\n";
  if($cookie!==null)$headers.="Cookie: PHPSESSID=".$cookie."\r\n";
  $body=['action'=>$action,'confirm'=>$confirm,'project_id'=>$project,'job_id'=>$job,'csrf'=>$token];
  $context=stream_context_create(['http'=>['method'=>'POST','header'=>$headers,
   'content'=>json_encode($body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>5]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/offline-jobs',false,$context);
  $line=$http_response_header[0]??'';
  verifyCancel(str_contains($line," $expected "),"expected $expected, received ".$line);
  $reply=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
  if($expected===202){verifyCancel($reply===['stop_state'=>'REQUESTED'],'request acknowledged');return;}
  verifyCancel($error===null?($reply['job']['status']??null)==='REJECTED':$reply===['error'=>$error],'safe cancel response');
 };
 foreach([false,true] as $running){
  $id='cancel-'.bin2hex(random_bytes(8));
  R::create($db,$u,$p,L::create($id,'keyword_research'));
  Q::enqueue($db,$u,$p,$id,['synthetic'=>true]);
  if($running)Q::claim($db,$u,$p,$id);
  $before=R::read($db,$u,$p,$id);
  $cancel($id,$p,null,$csrf,401,'UNAUTHENTICATED');
  $cancel($id,$p,$sid,'',403,'FORBIDDEN');
  $cancel($id,$p,$sid,bin2hex(random_bytes(32)),403,'FORBIDDEN');
  $cancel($id,$f->projects[1],$sid,$csrf,409,'JOB_CONFLICT');
  foreach(['tenant_memberships','project_memberships'] as $table){
   $db->prepare("UPDATE $table SET revoked_at=UTC_TIMESTAMP() WHERE user_id=?")->execute([$u]);
   if($table==='tenant_memberships')$cancel($id,$p,$sid,$csrf,401,'UNAUTHENTICATED');
   else $cancel($id,$p,$sid,$csrf,403,'FORBIDDEN');
   $db->prepare("UPDATE $table SET revoked_at=NULL WHERE user_id=?")->execute([$u]);
  }
  verifyCancel(R::read($db,$u,$p,$id)===$before,'denied requests leave snapshot intact');
  if($running){
   $cancel($id,$p,$sid,$csrf,409,'JOB_CONFLICT');
   verifyCancel(R::read($db,$u,$p,$id)===$before,'running job stays held');
   $cancel($id,$p,$sid,$csrf,409,'JOB_CONFLICT','request_stop',true);
   AIVisiory\Services\OfflineJobStop::arm($db,$u,$p,$id);
   $cancel($id,$p,$sid,$csrf,422,'INVALID_REQUEST','request_stop');
   $cancel($id,$p,null,$csrf,401,'UNAUTHENTICATED','request_stop',true);
   $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND project_id=?')->execute([$u,$p]);
   $cancel($id,$p,$sid,$csrf,403,'FORBIDDEN','request_stop',true);
   $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE user_id=? AND project_id=?')->execute([$u,$p]);
   try{
    AIVisiory\Services\OfflineJobStop::request($db,$f->other,$p,$id);
    throw new RuntimeException('another user stopped the job');
   }catch(DomainException $e){verifyCancel($e->getMessage()==='JOB_NOT_FOUND','same project different user');}
   $cancel($id,$p,$sid,'bad',403,'FORBIDDEN','request_stop',true);
   $cancel($id,$f->projects[1],$sid,$csrf,409,'JOB_CONFLICT','request_stop',true);
   verifyCancel(R::read($db,$u,$p,$id)['stop_state']==='AVAILABLE','no side effects');
   for($i=0;$i<2;$i++)$cancel($id,$p,$sid,$csrf,202,null,'request_stop',true);
   verifyCancel(R::read($db,$u,$p,$id)['status']==='RUNNING','no premature release');
   try{
    AIVisiory\Services\OfflineJobResultStore::complete($db,$u,$p,$id,2,['ok'=>true]);
    throw new RuntimeException('result after stop');
   }catch(DomainException $e){verifyCancel($e->getMessage()==='STOP_REQUESTED','publication blocked');}
  }else{
   $cancel($id,$p,$sid,$csrf,200);
   $cancel($id,$p,$sid,$csrf,409,'JOB_CONFLICT','request_stop',true);
   $after=R::read($db,$u,$p,$id);
   $cancel($id,$p,$sid,$csrf,200);
   verifyCancel($after['status']==='REJECTED' && R::read($db,$u,$p,$id)===$after,'idempotent pre-dispatch cancel');
  }
 }
 $id='finish-'.bin2hex(random_bytes(8));
 R::create($db,$u,$p,L::create($id,'keyword_research'));
 Q::enqueue($db,$u,$p,$id,['synthetic'=>true]);
 Q::claim($db,$u,$p,$id);
 AIVisiory\Services\OfflineJobStop::arm($db,$u,$p,$id);
 AIVisiory\Services\OfflineJobResultStore::complete($db,$u,$p,$id,2,['ok'=>true]);
 $cancel($id,$p,$sid,$csrf,409,'JOB_CONFLICT','request_stop',true);
 verifyCancel(AIVisiory\Services\OfflineJobStop::finish($db,$u,$p,$id,false)['status']==='SUCCEEDED','completed job wins');
 $id='expired-'.bin2hex(random_bytes(8));
 R::create($db,$u,$p,L::create($id,'keyword_research'));
 Q::enqueue($db,$u,$p,$id,['synthetic'=>true]);
 Q::claim($db,$u,$p,$id);
 AIVisiory\Services\OfflineJobStop::arm($db,$u,$p,$id,0);
 $cancel($id,$p,$sid,$csrf,409,'JOB_CONFLICT','request_stop',true);
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'HTTP cancellation ACL, CSRF, revocation, replay and RUNNING refusal']).PHP_EOL;
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 if(is_file($log))unlink($log);
 if($sid){
  $file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;
  if(is_file($file))unlink($file);
 }
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)
  $db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}
