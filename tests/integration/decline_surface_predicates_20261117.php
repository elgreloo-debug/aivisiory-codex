<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge,Executor};
use AIVisiory\Services\{JobSupervisor,OfflineJobQueue as Queue,OfflineJobResultStore as Results};
use AIVisiory\Security\Security;
$extended=($argv[1]??'')==='--extended';
$positive=($argv[1]??'')==='--positive';
$shapes=($argv[1]??'')==='--shape-controls';
if(isset($argv[1])&&!$extended&&!$positive&&!$shapes)throw new InvalidArgumentException('UNKNOWN_TEST_MODE');
if($extended||$positive||$shapes)require_once __DIR__.'/../support/DeclineSurfaceCases.php';
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$n=0;$profiles=[];$server=null;$sid=null;$log=tempnam('/tmp','decline-surface-');$oldPilot=getenv('AIVISIORY_PILOT_LIMITS');
function surfaceCheck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function surfaceClear(PDO $db,int $u,int $p,string $id):void{
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=? AND job_id=?')->execute([$u,$p,$id]);
}
try{
 putenv('AIVISIORY_PILOT_LIMITS=YES');
 session_start(Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0');if(!$socket)throw new RuntimeException('PORT_UNAVAILABLE');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_START_FAILED');
 $ready=false;for($i=0;$i<50;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 $post=function(array $data,string $key,string $lang,bool $stateless=false)use($address,$p,$csrf,$sid):array{
  $request=['project_id'=>$p,'csrf'=>$csrf,'service'=>'decline_detection','lang'=>$lang];
  if($stateless)$request['input']=$data;else $request+=['report_kind'=>'service','data'=>$data,'request_key'=>$key];
  $body=json_encode($request,JSON_THROW_ON_ERROR);
  $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>$body,'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/'.($stateless?'local-analyze':'local-reports'),false,$context);if($raw===false)throw new RuntimeException('HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],json_decode($raw,true,64,JSON_THROW_ON_ERROR)];
 };
 $count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');
 foreach([false,true] as $content)foreach([false,true] as $imported)foreach(($shapes?['en']:['en','ru','ua']) as $lang)foreach(($positive?[0,1]:[0]) as $variant){
  $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]],'_source_context'=>['sampled'=>true]];
  if($content)$data['content_context']=['page_url'=>'https://example.com/surface','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($imported)$data['_input_origin']='USER_IMPORTED';
  if($positive)$data=declinePositiveSurfaceData($data,$content,$variant);$expectedAdvice=$positive&&$variant===0?1:0;
  $baseKey=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,$baseKey,$lang);$id=$saved['report_id'];$original=Store::get($db,$f->tenant,$u,$p,$id);
  $bad=$data;$bad['history'][1]['date']=$bad['history'][0]['date'];$cases=[['duplicate-date',$bad,'INVALID_HISTORY','INVALID_HISTORY']];
  $bad=$data;$bad['history'][1]['value']='80';$cases[]=['numeric-string',$bad,'INVALID_NUMERIC_METRIC','INVALID_REQUEST'];
  if($content){$bad=$data;$bad['content_context']=null;$cases[]=['null-content',$bad,'INVALID_CONTENT_CONTEXT','INVALID_CONTENT_CONTEXT'];$bad=$data;$bad['_source_context']['timezone']='Europe/Kyiv';$cases[]=['timezone-conflict',$bad,'INVALID_SOURCE_TIMEZONE','INVALID_SOURCE_TIMEZONE'];}
  if($extended)$cases=declineExtendedSurfaceCases($data,$content);
  if($shapes){
   $cases=array_merge($cases,declineShapeSurfaceCases($data,$content),declineExtendedSurfaceCases($data,$content));
   $cases[]=['history-366',declineHistoryBoundary($data,366),'INVALID_HISTORY','INVALID_HISTORY'];
   $labels=array_column($cases,0);
   surfaceCheck(count(array_unique($labels))===count($labels),'unique rejection cases');
   $limit=declineHistoryBoundary($data,365);
   if($content)$limit['content_context']['page_url']=str_pad('https://example.com/',2048,'a');
   $limitKey=bin2hex(random_bytes(16));
   foreach([true,false] as $stateless){
    [$status,$reply]=$post($limit,$limitKey,$lang,$stateless);
    surfaceCheck($status===($stateless?200:201),'365 HTTP status '.$status);
    $result=$stateless?$reply['result']['result']:$reply['saved']['result'];
    surfaceCheck($result['metrics']['points_checked']===365&&$result['metrics']['alerts']===1,'365 HTTP metrics');
   }
   $limitId=$reply['report_id'];
   $limitJob=JobBridge::prepare($db,$f->tenant,$u,$p,$limitId,$limit,$lang);
   $limitRun=JobSupervisor::run($db,$u,$p,$limitJob['job_id'],8);
   surfaceCheck($limitRun['status']==='SUCCEEDED'&&$limitRun['stop_confirmed'],'365 worker completed');
   $limitResult=Results::read($db,$u,$p,$limitJob['job_id']);
   surfaceCheck($limitResult['metrics']['points_checked']===365&&$limitResult['metrics']['alerts']===1,'365 worker metrics');
   surfaceClear($db,$u,$p,$limitJob['job_id']);
  }
  if($positive){$cases=[];[$status,$reply]=$post($data,$baseKey,$lang);surfaceCheck($status===200&&$reply['replayed']&&$reply['report_id']===$id,'positive HTTP samekey replay');$r=$reply['saved']['result'];surfaceCheck($r['metrics']['alerts']===1&&count($r['recommendations'])===$expectedAdvice,'positive HTTP observations/advice');surfaceCheck($r['detail']['alerts'][0]['comparison_days']===($content?1:2),'positive HTTP calendar');if($content)surfaceCheck($r['detail']['content_context']['page_url']===$data['content_context']['page_url'],'HTTP exact URL identity');}
  foreach($cases as [$label,$bad,$error,$httpError]){
   $count->execute([$f->tenant]);$before=(int)$count->fetchColumn();$key=bin2hex(random_bytes(16));
   if($shapes){
    try{Executor::run('decline_detection',$bad,$p,$lang);throw new LogicException('INVALID_EXECUTOR_ACCEPT');}catch(InvalidArgumentException $e){surfaceCheck($e->getMessage()===$error,'executor '.$label);}
    [$status,$reply]=$post($bad,$key,$lang,true);surfaceCheck($status===422&&($reply['error']??null)==='INVALID_REQUEST','stateless HTTP '.$label.' status='.$status.' error='.($reply['error']??'missing'));
   }
   try{Store::save($db,$f->tenant,$u,$p,'decline_detection',$bad,$key,$lang);throw new LogicException('INVALID_STORE_ACCEPT');}catch(InvalidArgumentException $e){surfaceCheck($e->getMessage()===$error,'Store '.$label);}
   [$status,$reply]=$post($bad,$key,$lang);surfaceCheck($status===422&&($reply['error']??null)===$httpError,'HTTP '.$label.' status='.$status.' error='.($reply['error']??'missing'));
   $count->execute([$f->tenant]);surfaceCheck((int)$count->fetchColumn()===$before&&!$db->inTransaction(),'atomic rejection '.$label);
   // Deliberate corruption of this test's own durable input checks defense in depth.
   // Public preparation cannot create this invalid input: it is report-hash-bound.
   $job=JobBridge::prepare($db,$f->tenant,$u,$p,$id,$data,$lang);$input=Queue::readInput($db,$u,$p,$job['job_id']);$input['data']=$bad;
   $db->prepare('UPDATE offline_analysis_job_inputs SET input_json=? WHERE user_id=? AND project_id=? AND job_id=?')->execute([Queue::encodeInput($input),$u,$p,$job['job_id']]);
   $run=JobSupervisor::run($db,$u,$p,$job['job_id'],8);surfaceCheck($run['status']==='FAILED'&&$run['stop_confirmed'],'worker rejects '.$label);
   surfaceCheck(Results::read($db,$u,$p,$job['job_id'])===null,'no invalid result '.$label);
   surfaceCheck(Store::get($db,$f->tenant,$u,$p,$id)===$original,'source report immutable '.$label);surfaceClear($db,$u,$p,$job['job_id']);
   [$status,$reply]=$post($data,$key,$lang);surfaceCheck($status===201&&($reply['replayed']??true)===false,'same rejected key can recover '.$label);
   surfaceCheck($reply['saved']['result']['metrics']['alerts']===1&&$reply['saved']['result']['recommendations']===[],'HTTP sampled observations/advice '.$label);
   if($extended||$shapes){$q=$db->prepare('DELETE FROM service_runs WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?');$q->execute([$reply['report_id'],$f->tenant,$p,$u]);surfaceCheck($q->rowCount()===1,'own corrected fixture removed');}
  }
  $job=JobBridge::prepare($db,$f->tenant,$u,$p,$id,$data,$lang);$run=JobSupervisor::run($db,$u,$p,$job['job_id'],8);surfaceCheck($run['status']==='SUCCEEDED'&&$run['stop_confirmed'],'valid worker recovery');surfaceCheck(($run['billing']['decision']??null)==='NO_BILLING_LINK','no billing link');$result=Results::read($db,$u,$p,$job['job_id']);
  surfaceCheck($result['metrics']['alerts']===1&&count($result['recommendations'])===$expectedAdvice&&$result['source']===($imported?'USER_IMPORTED':'USER_SUPPLIED_DATA'),'worker sampled observations and origin');surfaceCheck($result['detail']['data_quality']['independently_verified']===false,'not provider authenticated');if($positive){surfaceCheck($result['detail']['alerts'][0]['comparison_days']===($content?1:2),'worker positive calendar');surfaceCheck($result['detail']['alerts'][0]['change_percent']==($content&&$variant===0?-100:-20),'worker literal percentage');if($content)surfaceCheck($result['detail']['content_context']['page_url']===$data['content_context']['page_url'],'worker URL identity');surfaceCheck(Store::get($db,$f->tenant,$u,$p,$id)===$original,'positive source immutable');}surfaceClear($db,$u,$p,$job['job_id']);
  $profiles[]=['content'=>$content,'imported'=>$imported,'lang'=>$lang,'variant'=>$variant,'invalid_cases'=>count($cases),'case_ids'=>array_column($cases,0)];
 }
 surfaceCheck((int)$db->query('SELECT COUNT(*) FROM wallet_accounts WHERE user_id='.$u)->fetchColumn()===0,'no customer wallet');
 echo json_encode(['status'=>'PASS','checks'=>$n,'case_set'=>$shapes?'shape-extended-365-366':($positive?'positive-boundaries':($extended?'extended-url-calendar-count-quality':'original')),'profiles'=>$profiles,'scope'=>$positive?'Accepted selected boundaries through real HTTP/Store/actual CLI worker;literal metrics/calendar/URL identity and quality advice;not exhaustive/full service acceptance':($shapes?'Shape, type, calendar, count, URL and limit controls through Executor/stateless and saved HTTP/Store/actual CLI worker,EN both branches and origins;':'Selected invalid predicates through real HTTP/Store/actual CLI worker;').'own durable-input corruption is not a public exploit;sampled suppression and recovery;not exhaustive/full service acceptance']).PHP_EOL;
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}if(is_file($log))unlink($log);
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);
 if($sid){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;if(is_file($file))unlink($file);}$f->cleanup();if($oldPilot===false)putenv('AIVISIORY_PILOT_LIMITS');else putenv('AIVISIORY_PILOT_LIMITS='.$oldPilot);
}
