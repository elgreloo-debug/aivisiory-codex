<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge};use AIVisiory\Services\{JobSupervisor,OfflineJobResultStore as Results};use AIVisiory\Security\Security;
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$n=0;$profiles=0;$server=null;$sid=null;$log=tempnam(sys_get_temp_dir(),'csv-quotes-');$oldPilot=getenv('AIVISIORY_PILOT_LIMITS');
$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);$n++;};
try{
 putenv('AIVISIORY_PILOT_LIMITS=YES');session_start(Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0');if(!$socket)throw new RuntimeException('PORT_FAILED');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_FAILED');
 $ready=false;for($i=0;$i<60;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 $post=static function(string $service,array $data,string $key,string $lang)use($p,$csrf,$sid,$address):array{
  $body=json_encode(['project_id'=>$p,'csrf'=>$csrf,'report_kind'=>'service','service'=>$service,'data'=>$data,'request_key'=>$key,'lang'=>$lang],JSON_THROW_ON_ERROR);
  $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>$body,'ignore_errors'=>true,'timeout'=>10]]);$raw=file_get_contents('http://'.$address.'/aivisiory/api/local-reports',false,$ctx);if(!is_string($raw))throw new RuntimeException('HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],json_decode($raw,true,64,JSON_THROW_ON_ERROR)];
 };
 $count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');
 foreach(['gsc','ga4'] as $service)foreach(['en','ru','uk','ua'] as $lang){
  $ga=$service==='ga4';$headers=$ga?['date','url','channel','sessions','conversions','revenue','currency']:['date','query','url','clicks','impressions','position'];$row=$ga?['20260101','https://example.com/','organic','10','1','1.25','USD']:['20260101','brand','https://example.com/','1','10','2'];$head=implode(',',$headers)."\r\n";
  $good=$row;$good[$ga?2:1]='"bränd, ""quoted"""';$data=['_csv'=>"\xEF\xBB\xBF".$head.implode(',',$good)."\r\n"];
  $valid=static function(array $r,string $surface)use($check,$ga):void{$check($r['source']==='USER_IMPORTED'&&$r['input_provenance']['independently_verified']===false,$surface.' imported unverified');$check($ga?($r['metrics']['sessions']===10&&$r['metrics']['revenue_cents']===125&&$r['metrics']['conversions']===1):($r['metrics']['clicks']===1&&$r['metrics']['impressions']===10&&(float)$r['metrics']['position']===2.0),$surface.' literal metrics');};
  $key=bin2hex(random_bytes(16));$id=Store::save($db,$f->tenant,$u,$p,$service,$data,$key,$lang)['report_id'];$original=Store::get($db,$f->tenant,$u,$p,$id);$valid($original['result'],'Store');
  [$status,$reply]=$post($service,$data,$key,$lang);$check($status===200&&$reply['replayed']===true&&$reply['report_id']===$id,'valid quoted HTTP replay');$valid($reply['saved']['result'],'HTTP replay');
  $bad=$row;$bad[array_key_last($bad)]='"'.$bad[array_key_last($bad)];$invalid=[$head.implode(',',$bad)];foreach(['br"and','"brand"x'] as $value){$bad=$row;$bad[$ga?2:1]=$value;$invalid[]=$head.implode(',',$bad);}
  foreach($invalid as $csv){$bad=['_csv'=>$csv];$key=bin2hex(random_bytes(16));$count->execute([$f->tenant]);$before=(int)$count->fetchColumn();
   try{Store::save($db,$f->tenant,$u,$p,$service,$bad,$key,$lang);throw new LogicException('INVALID_CSV_SAVED');}catch(InvalidArgumentException $e){$check($e->getMessage()==='INVALID_CSV_QUOTE','Store precise quote rejection');}
   [$status,$reply]=$post($service,$bad,$key,$lang);$check($status===422&&$reply['error']==='INVALID_REQUEST','HTTP malformed quote rejection');$count->execute([$f->tenant]);$check((int)$count->fetchColumn()===$before&&!$db->inTransaction(),'no invalid write/transaction');$check(Store::get($db,$f->tenant,$u,$p,$id)===$original,'prior report immutable');
   [$status,$reply]=$post($service,$data,$key,$lang);$check($status===201&&$reply['replayed']===false&&$reply['charged_cents']===0,'rejected key recovers without charge');$valid($reply['saved']['result'],'corrected HTTP');
  }
  $job=JobBridge::prepare($db,$f->tenant,$u,$p,$id,$data,$lang);$run=JobSupervisor::run($db,$u,$p,$job['job_id'],8);$check($run['status']==='SUCCEEDED'&&$run['stop_confirmed']&&($run['billing']['decision']??null)==='NO_BILLING_LINK','real child after valid CSV normalization');$valid(Results::read($db,$u,$p,$job['job_id']),'worker');$check(Store::get($db,$f->tenant,$u,$p,$id)===$original,'worker source immutable');$profiles++;
 }
 $check((int)$db->query('SELECT COUNT(*) FROM wallet_accounts WHERE user_id='.$u)->fetchColumn()===0,'no wallet');
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'Actual authenticated PHP/HTTP/MySQL/Store/real child,GSC+GA4 EN/RU/UK/UA;malformed quotes422/no writes,corrected key recovery,valid quoted Unicode metrics and unchanged currency units/replay/source;worker receives normalized canonical input;not raw malformed worker input/provider/customer CSV acceptance']).PHP_EOL;
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}if(is_file($log))unlink($log);
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$p,$u]);if($sid){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;if(is_file($file))unlink($file);}$f->cleanup();if($oldPilot===false)putenv('AIVISIORY_PILOT_LIMITS');else putenv('AIVISIORY_PILOT_LIMITS='.$oldPilot);
}
