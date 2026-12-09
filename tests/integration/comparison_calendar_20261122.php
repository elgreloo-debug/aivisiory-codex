<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
use AIVisiory\ServiceWorkbench\{Store,SavedMetricComparison as C,ReportComparison as R};
$oldZone=date_default_timezone_get();date_default_timezone_set('UTC');$oldPilot=getenv('AIVISIORY_PILOT_LIMITS');putenv('AIVISIORY_PILOT_LIMITS=YES');
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$server=null;$sid=null;$log=tempnam(sys_get_temp_dir(),'comparison-calendar-');$n=0;$profiles=0;
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
try{
 session_start(\AIVisiory\Security\Security::sessionOptions(false));$sid=session_id();$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0');if(!$socket)throw new RuntimeException('PORT_FAILED');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open([PHP_BINARY,'-d','date.timezone=Pacific/Apia','-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_FAILED');
 $ready=false;for($i=0;$i<60;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 $get=static function(int $a,int $b,string $lang='en',array $filters=[])use($address,$p,$sid):array{
  $query=http_build_query(['project_id'=>$p,'report_kind'=>'service','compare_baseline'=>$a,'compare_current'=>$b,'group_by'=>'__metrics','lang'=>$lang,'comparison_filters'=>$filters]);
  $context=stream_context_create(['http'=>['header'=>"Cookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/local-reports?'.$query,false,$context);if(!is_string($raw))throw new RuntimeException('HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],json_decode($raw,true,64,JSON_THROW_ON_ERROR)];
 };
 $pairs=[];$load=static fn(int $id):array=>Store::get($db,$f->tenant,$u,$p,$id);
 foreach(['en','ru','uk','ua'] as $lang)foreach([false,true] as $content)foreach([false,true] as $imported){
  $saved=[];
  foreach([
   [['date'=>'2011-12-30','value'=>100],['date'=>'2011-12-31','value'=>80]],
   [['date'=>'2012-01-01','value'=>100],['date'=>'2012-01-02','value'=>90]],
   [['date'=>'2012-01-01','value'=>100],['date'=>'2012-01-02','value'=>90],['date'=>'2012-01-03','value'=>90]],
  ] as $history){
   $data=['history'=>$history,'_source_context'=>['property'=>'example.com','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false]];
   if($content)$data['content_context']=['page_url'=>'https://example.com/calendar','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($imported)$data['_input_origin']='USER_IMPORTED';
   $saved[]=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,bin2hex(random_bytes(16)),$lang)['report_id'];
  }
  $originals=array_map($load,$saved);[$a,$b,$long]=$saved;$check(C::get($db,$f->tenant,$u,$p,$a,$a)['status']==='COMPARABLE','stored self comparison UTC');
  [$status,$reply]=$get($a,$a,$lang);$check($status===200&&$reply['comparison']['status']==='COMPARABLE','actual Apia-server self comparison');
  [$status,$reply]=$get($a,$b,$lang);$c=$reply['comparison']??[];$check($status===200&&($c['status']??null)==='COMPARABLE','actual Apia-server equal Gregorian duration');
  $rows=array_column($c['groups'],null,'metric');$check($rows['alerts']['change']['before']===1&&$rows['alerts']['change']['after']===0,'literal measured alerts1 to0');
  $check($c['comparison_version']===R::VERSION&&$c['baseline']['method_version']===$c['current']['method_version'],'isolated comparison version, source method unchanged');
  [$status,$reply]=$get($a,$long,$lang);$c=$reply['comparison']??[];$check($status===200&&($c['status']??null)==='INCOMPARABLE'&&array_unique(array_column($c['groups'],'reason'))===['PERIOD_SCOPE_MISMATCH'],'actual unequal periods do not manufacture changes');
  $check(array_map($load,$saved)===$originals,'saved sources unchanged by self/equal/unequal comparisons');$pairs[]=[$a,$b];$profiles++;
 }
 $foreign=Store::save($db,$f->tenant,$f->other,$p,'decline_detection',['history'=>[['date'=>'2011-12-30','value'=>100],['date'=>'2011-12-31','value'=>80]]],bin2hex(random_bytes(16)))['report_id'];
 $snapshot=static function()use($db,$f):array{$q=$db->prepare('SELECT id,report_json FROM service_runs WHERE tenant_id=? ORDER BY id');$q->execute([$f->tenant]);return $q->fetchAll(PDO::FETCH_KEY_PAIR);};[$a,$b]=$pairs[0];
 $fixture=$load($b)['result'];
 $fixture['metric_provenance']['alerts']['period']['end']='2012-01-03';
 $db->prepare('UPDATE service_runs SET report_json=? WHERE id=? AND tenant_id=?')->execute([json_encode($fixture,JSON_THROW_ON_ERROR),$b,$f->tenant]);
 $before=$snapshot();
 [$status,$reply]=$get($a,$b);
 $check($status===200&&$reply['comparison']['status']==='PARTIAL_COMPARISON','unfiltered report retains mixed status');
 $measured=$reply['display']['changes'][0]['metric']??'';
 $groups=array_column($reply['comparison']['groups'],null,'metric');
 $matching=array_keys(array_filter($groups,static fn(array $group):bool=>$group['change']!==null))[0];
 [$status,$reply]=$get($a,$b,'ru',['metric'=>'alerts']);
 $check($status===200&&$reply['comparison']['status']==='INCOMPARABLE'&&$reply['comparison']['total_groups']===1,'selected unmeasured metric is incomparable');
 $check($reply['comparison']['groups'][0]['reason']==='PERIOD_SCOPE_MISMATCH'&&$reply['display']['changes']===[]&&$reply['display']['not_measured'][0]['reason']==='Периоды различаются или несопоставимы.','Russian display preserves the specific period reason');
 [$status,$reply]=$get($a,$b,'en',['metric'=>$matching]);
 $check($status===200&&$reply['comparison']['status']==='COMPARABLE'&&$reply['comparison']['reason']===null&&$reply['comparison']['total_groups']===1&&$reply['display']['changes'][0]['metric']===$measured,'selected measured metric is comparable');
 [$status,$reply]=$get($a,$b,'ua',['metric'=>'absent_metric']);
 $check($status===200&&$reply['comparison']['status']==='INCOMPARABLE'&&$reply['comparison']['reason']==='NO_MATCHING_METRICS'&&$reply['comparison']['total_groups']===0,'empty filter has a distinct reason');

 [$status,$reply]=$get($a,$foreign);$check($status===404&&$reply['error']==='NOT_FOUND','foreign user report hidden');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND user_id=? AND project_id=?')->execute([$f->tenant,$u,$p]);
 [$status,$reply]=$get($a,$b);$check($status===403&&$reply['error']==='FORBIDDEN','real revoked access denied');
 $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=? AND user_id=? AND project_id=?')->execute([$f->tenant,$u,$p]);
 [$status,$reply]=$get($a,$b);$check($status===200&&$reply['comparison']['status']==='PARTIAL_COMPARISON','authorized recovery');
 $check($snapshot()===$before&&count($before)===49,'comparisons and denials never rewrite source history');
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'locales'=>4,'branches'=>2,'origins'=>2,'http_server_timezone'=>'Pacific/Apia','comparison_version'=>R::VERSION,'scope'=>'Actual MySQL/authenticated HTTP scalar comparison, literal Gregorian durations/alerts, foreign/revoked denial/recovery and immutable saved history;not full P05/UI/PDF or host acceptance']).PHP_EOL;
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}if(is_file($log))unlink($log);
 $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();
 if($sid){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;if(is_file($file))unlink($file);}
 date_default_timezone_set($oldZone);if($oldPilot===false)putenv('AIVISIORY_PILOT_LIMITS');else putenv('AIVISIORY_PILOT_LIMITS='.$oldPilot);
}
