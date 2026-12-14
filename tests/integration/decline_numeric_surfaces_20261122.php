<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\ServiceWorkbench\{Executor,Store,JobBridge};
use AIVisiory\Services\{JobSupervisor,OfflineJobResultStore as Results};
// Literal independent oracles; never derive expected alert counts from production output.
$cases=[
 ['decimal-inclusive',false,0.1,0.08,1,-20.0],
 ['decimal-above',false,0.1,0.08000000000000002,0,null],
 ['subnormal-zero',false,5e-324,0.0,1,-100.0],
 ['subnormal-equal',false,5e-324,5e-324,0,null],
 ['maximum-zero',false,PHP_FLOAT_MAX,0.0,1,-100.0],
 ['count-below',true,9007199254740991,7205759403792792,1,-20.0],
 ['count-above',true,9007199254740991,7205759403792793,0,null],
 ['count-zero',true,0,0,0,null],
 // 100 × (15999 − 20000) / 20000 = −20.005, a half-cent rounding tie.
 ['daily-rounding-tie',true,20000,15999,1,-20.01],
 // −19.995 would display as −20.00, but the exact drop misses the threshold.
 ['daily-just-outside-threshold',true,20000,16001,0,null],
 ['subnormal-percent',false,1e-320,8e-321,1,-20.0],
 ['safe-count-percent',true,9007199254740000,7205309043829264,1,-20.0],
];
// Reuse transport/fixture boundaries for an independent quality truth table, not more numeric cases.
$qualityMode=($argv[1]??'')==='--quality-controls';
$csvMode=($argv[1]??'')==='--csv-controls';
$scopeMode=($argv[1]??'')==='--source-scope-controls';
$recommendationMode=($argv[1]??'')==='--recommendation-controls'||$scopeMode||$csvMode;
$precisionMode=($argv[1]??'')==='--precision-controls'||$recommendationMode;
if(isset($argv[1])&&!$qualityMode&&!$precisionMode)throw new InvalidArgumentException('UNKNOWN_TEST_MODE');
if($qualityMode)$cases=[
 ['quality-absent',false,100,80,1,-20.0,null,1,[]],
 ['quality-explicit-clean',false,100,80,1,-20.0,['complete'=>true,'sampled'=>false],1,[]],
 ['quality-incomplete',false,100,80,1,-20.0,['complete'=>false],0,['DECLARED_INCOMPLETE']],
 ['quality-incomplete-sampled',false,100,80,1,-20.0,['complete'=>false,'sampled'=>true],0,['DECLARED_INCOMPLETE','DECLARED_SAMPLED']],
 ['quality-content-clean',true,100,80,1,-20.0,['complete'=>true,'sampled'=>false],1,[]],
 ['quality-content-sampled',true,100,80,1,-20.0,['complete'=>true,'sampled'=>true],0,['DECLARED_SAMPLED']],
];
if($recommendationMode)$cases=[['advice-decimal-a',false,100,79.981,1,-20.02],['advice-decimal-b',false,100,79.982,1,-20.02],['advice-count-a',true,9007199254740991,7000000000000001,1,-22.28],['advice-count-b',true,9007199254740991,7000000000000002,1,-22.28]];
if($scopeMode){
 $scopeA=['property'=>'resource-a','timezone'=>'UTC','filters'=>['country'=>'UA','device'=>'mobile'],'complete'=>true,'sampled'=>false];$scopeB=$scopeA;$scopeB['property']='resource-b';$scopeC=$scopeA;$scopeC['filters']['country']='US';
 $hashA='c0dab593c29abd5edfc4d87c6daf4892ec611159e2c086907c5dc75b44427c48';$hashB='3375cd82b42b5490777db9b467d6a89374985986adfb4c8a72c3b14987ca7aa4';$hashC='51aef1b61fbc0d530d74f45bb68f602877bd3c9bc9ce8fc08b848ddaed814f28';
 $cases=[['scope-generic-a',false,100,80,1,-20.0,$scopeA,$hashA],['scope-generic-b',false,100,80,1,-20.0,$scopeB,$hashB],['scope-content-a',true,100,80,1,-20.0,$scopeA,$hashA],['scope-content-c',true,100,80,1,-20.0,$scopeC,$hashC]];
}
if($csvMode)$cases=[['csv-decimal-below',false,0.1,0.07999999999999999,1,-20.0,'0.07999999999999999','0.1'],['csv-decimal-large',false,100,79.981,1,-20.02,'79.981','100'],['csv-count-a',true,9007199254740991,7000000000000001,1,-22.28,'7000000000000001','9007199254740991'],['csv-count-b',true,9007199254740991,7000000000000002,1,-22.28,'7000000000000002','9007199254740991']];
$oldPrecision=ini_get('serialize_precision');if($precisionMode)ini_set('serialize_precision','3');
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$server=null;$sid=null;$log=tempnam(sys_get_temp_dir(),'numeric-surfaces-');$oldPilot=getenv('AIVISIORY_PILOT_LIMITS');$n=0;$profiles=0;
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
try{
 putenv('AIVISIORY_PILOT_LIMITS=YES');
 session_start(\AIVisiory\Security\Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0');if(!$socket)throw new RuntimeException('PORT_FAILED');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open(array_merge([PHP_BINARY],$precisionMode?['-d','serialize_precision=3']:[],['-S',$address,'-t','public','scripts/dev_router.php']),[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_FAILED');
 $ready=false;for($i=0;$i<60;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 $post=static function(array $data,bool $saved,string $key)use($address,$p,$csrf,$sid):array{
  $body=['project_id'=>$p,'csrf'=>$csrf,'service'=>'decline_detection','lang'=>'en'];if($saved)$body+=['report_kind'=>'service','data'=>$data,'request_key'=>$key];else $body['input']=$data;
  // Encode test requests independently at PHP round-trip precision; the server deliberately uses3.
  $setting=ini_get('serialize_precision');try{ini_set('serialize_precision','-1');$encoded=json_encode($body,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);}finally{ini_set('serialize_precision',$setting);}
  $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>$encoded,'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/'.($saved?'local-reports':'local-analyze'),false,$context);if(!is_string($raw))throw new RuntimeException('HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],json_decode($raw,true,64,JSON_THROW_ON_ERROR)];
 };
 $export=static function(int $id,int $project)use($address,$sid):array{
  $ctx=stream_context_create(['http'=>['method'=>'GET','header'=>"Cookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'ignore_errors'=>true,'timeout'=>10]]);$raw=file_get_contents('http://'.$address.'/aivisiory/api/local-reports?'.http_build_query(['project_id'=>$project,'report_kind'=>'service','report_id'=>$id,'format'=>'csv']),false,$ctx);if(!is_string($raw))throw new RuntimeException('CSV_HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],implode("\n",$http_response_header),$raw];
 };
 foreach($cases as $case)foreach([false,true] as $imported){
  [$label,$content,$previous,$current,$expected,$percent]=$case;
  $context=($qualityMode||$scopeMode)?$case[6]:($recommendationMode?['complete'=>true,'sampled'=>false]:['sampled'=>true]);$expectedAdvice=$qualityMode?$case[7]:($recommendationMode?1:0);$expectedReasons=$qualityMode?$case[8]:($recommendationMode?[]:['DECLARED_SAMPLED']);
  $data=['history'=>[['date'=>'2026-01-01','value'=>$previous],['date'=>'2026-01-02','value'=>$current]]];if($context!==null)$data['_source_context']=$context;
  if($content)$data['content_context']=['page_url'=>'https://example.com/numeric','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($imported)$data['_input_origin']='USER_IMPORTED';$origin=$imported?'USER_IMPORTED':'USER_SUPPLIED_DATA';
  $scopeHash=$scopeMode?$case[7]:null;
  $validate=static function(array $r,string $surface)use($check,$label,$expected,$percent,$previous,$current,$qualityMode,$context,$expectedAdvice,$expectedReasons,$recommendationMode,$scopeMode,$scopeHash):void{
   $check(($r['metrics']['alerts']??null)===$expected,$label.' '.$surface.' alert oracle');
   $alerts=$r['detail']['alerts']??[];$check(count($alerts)===$expected,$label.' '.$surface.' detail count');
   if($expected){$a=$alerts[0];$check((float)$a['previous']===(float)$previous&&(float)$a['current']===(float)$current,$label.' '.$surface.' numeric identity');$check($a['comparison_days']===1&&(float)$a['change_percent']===$percent,$label.' '.$surface.' percent/calendar');}
   $check(is_array($r['recommendations']??null)&&count($r['recommendations'])===$expectedAdvice,$label.' '.$surface.' literal advice count');
   if($recommendationMode){$rec=$r['recommendations'][0];$check((float)$rec['evidence']['observations']['current']===(float)$current&&(float)$rec['evidence']['observations']['previous']===(float)$previous,$label.' '.$surface.' exact advice observations');$check(is_string($rec['recommendation_id'])&&preg_match('/^[a-f0-9]{32}$/D',$rec['recommendation_id'])===1,$label.' '.$surface.' advice identity present');}
   if($scopeMode){$check(($r['recommendations'][0]['evidence']['observations']['declared_source_context_sha256']??null)===$scopeHash,$label.' '.$surface.' literal scope digest');$actual=$r['metric_provenance']['alerts']['sample_scope']['source_context']??null;$expectedContext=$context;if(is_array($actual)){ksort($actual);ksort($actual['filters']);}ksort($expectedContext);ksort($expectedContext['filters']);$check($actual===$expectedContext,$label.' '.$surface.' exact referenced scope');$check($r['input_provenance']['independently_verified']===false,$label.' '.$surface.' declaration not verification');}
   if($qualityMode){
    $q=$r['detail']['data_quality'];
    $check($q['recommendations_suppressed']===($expectedReasons!==[])&&array_column($q['reasons'],'code')===$expectedReasons,$label.' '.$surface.' suppression and exact reasons');
    // MySQL JSON object key order is not semantic; preserve strict values/types after sorting keys.
    $declared=$q['declared_contexts'];$expectedDeclared=$context===null?[]:['dataset'=>$context];
    foreach($declared as &$flags)ksort($flags);unset($flags);foreach($expectedDeclared as &$flags)ksort($flags);unset($flags);
    $check($q['independently_verified']===false&&$declared===$expectedDeclared,$label.' '.$surface.' declarations never become verification');
    if($expectedAdvice){$e=$r['recommendations'][0]['evidence']['observations'];$check((float)$e['previous']===100.0&&(float)$e['current']===80.0&&(float)$e['change_percent']===-20.0,$label.' '.$surface.' advice evidence retains measured drop');}
   }
  };
  $validate(Executor::run('decline_detection',$data,$p,'en'),'executor');
  [$status,$reply]=$post($data,false,bin2hex(random_bytes(16)));$check($status===200&&$reply['charged_cents']===0&&$reply['billing_status']==='NOT_BILLABLE',$label.' stateless HTTP');
  // Stateless returns the low-level processor envelope; workbench reports use detail.
  $low=$reply['result']['result'];$check($low['metrics']['alerts']===$expected&&count($low['alerts'])===$expected,$label.' stateless oracle');if($expected){$check((float)$low['alerts'][0]['change_percent']===$percent,$label.' stateless percent');$check((float)$low['alerts'][0]['previous']===(float)$previous&&(float)$low['alerts'][0]['current']===(float)$current,$label.' stateless numeric identity');}
  if($qualityMode){$q=$low['data_quality'];$check($q['recommendations_suppressed']===($expectedReasons!==[])&&array_column($q['reasons'],'code')===$expectedReasons&&$q['independently_verified']===false,$label.' stateless quality truth table');}
  $key=bin2hex(random_bytes(16));$id=Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,$key,'en')['report_id'];$before=Store::get($db,$f->tenant,$u,$p,$id);$validate($before['result'],'store');
  if($precisionMode&&$label==='decimal-inclusive'){
   $different=$data;$different['history'][1]['value']=0.08000000000000002;
   try{Store::save($db,$f->tenant,$u,$p,'decline_detection',$different,$key,'en');throw new LogicException('DISTINCT_INPUT_REPLAYED');}catch(DomainException $e){$check($e->getMessage()==='IDEMPOTENCY_CONFLICT','distinct input conflicts under low precision');}
   try{JobBridge::prepare($db,$f->tenant,$u,$p,$id,$different,'en');throw new LogicException('DISTINCT_INPUT_BOUND');}catch(DomainException $e){$check($e->getMessage()==='REPORT_INPUT_MISMATCH','distinct input cannot bind under low precision');}
   ini_set('serialize_precision','-1');try{$check(Store::save($db,$f->tenant,$u,$p,'decline_detection',$data,$key,'en')['replayed']===true,'same input replay independent of precision setting');}finally{ini_set('serialize_precision','3');}
  }
  [$status,$reply]=$post($data,true,$key);$check($status===200&&$reply['replayed']===true&&$reply['report_id']===$id&&$reply['charged_cents']===0,$label.' saved HTTP replay');$validate($reply['saved']['result'],'saved HTTP');
  if($csvMode){
   [$csvStatus,$headers,$raw]=$export($id,$p);$check($csvStatus===200&&str_contains(strtolower($headers),'text/csv'),'authorized CSV HTTP');$stream=fopen('php://temp','w+');fwrite($stream,$raw);rewind($stream);$check(fgetcsv($stream,0,',','"','')===['field','value'],'actual CSV header');$cells=[];while(($row=fgetcsv($stream,0,',','"',''))!==false)$cells[$row[0]]=$row[1];fclose($stream);
   $check(($cells['result.detail.alerts.0.current']??null)===$case[6]&&($cells['result.detail.alerts.0.previous']??null)===$case[7],'actual CSV exact literal observations');
   $check(($cells['result.recommendations.0.evidence.observations.current']??null)===$case[6],'actual CSV exact advice evidence');$check(($cells['result.metrics.points_checked']??null)==='2','CSV metric preserved');$check(Store::get($db,$f->tenant,$u,$p,$id)===$before,'CSV read leaves stored report immutable');
   if($label==='csv-decimal-below'&&!$imported){[$denied,,$body]=$export($id,$f->projects[1]);$check($denied===404&&!str_starts_with($body,'field,value'),'CSV wrong project denied');$db->prepare('DELETE FROM project_memberships WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$f->tenant,$p,$u]);try{[$denied,,$body]=$export($id,$p);$check($denied===403&&!str_starts_with($body,'field,value'),'CSV revoked membership denied');}finally{$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$f->tenant,$p,$u]);}[$restored]=$export($id,$p);$check($restored===200,'CSV membership recovery');}
  }
if($recommendationMode)$check($reply['saved']['result']['recommendations'][0]['recommendation_id']===$before['result']['recommendations'][0]['recommendation_id'],'saved HTTP replay retains exact durable advice identity');
  $job=JobBridge::prepare($db,$f->tenant,$u,$p,$id,$data,'en');
  if($precisionMode){
   // Same trusted production child/watchdog, explicitly configured with the problematic setting.
   $command=\AIVisiory\Services\OfflineWorkerLimits::command(dirname(__DIR__,2).'/scripts/run_claimed_job.php',[(string)$u,(string)$p,$job['job_id'],'--report-connection']);
   array_splice($command,1,0,['-d','serialize_precision=3']);$run=JobSupervisor::runWithTrustedCommand($db,$u,$p,$job['job_id'],8,$command,true);
  }else $run=JobSupervisor::run($db,$u,$p,$job['job_id'],8);$check($run['status']==='SUCCEEDED'&&$run['stop_confirmed']&&($run['billing']['decision']??null)==='NO_BILLING_LINK',$label.' actual child');
  $result=Results::read($db,$u,$p,$job['job_id']);$validate($result,'worker');$check($result['source']===$origin,$label.' origin retained');$check(Store::get($db,$f->tenant,$u,$p,$id)===$before,$label.' source immutable');$profiles++;if($precisionMode)$check(ini_get('serialize_precision')==='3','all boundaries restore caller precision');
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'cases'=>array_column($cases,0),'quality_controls'=>$qualityMode,'precision_controls'=>$precisionMode,'recommendation_controls'=>$recommendationMode,'source_scope_controls'=>$scopeMode,'csv_controls'=>$csvMode,'scope'=>match(true){$csvMode=>'Actual precision3 server/HTTP/Store/CSV exports/real child;8EN profiles,both branches/origins;literal CSV values,immutable source,wrong-project and revocation/recovery;not full export acceptance',$scopeMode=>'Actual precision3 HTTP/Store/real child;8EN profiles,both branches/origins;literal declared-scope digest and exact report provenance,no source verification;not full acceptance',$recommendationMode=>'Actual low-precision PHP HTTP/Store/real child advice evidence and identity fields;8profiles both branches/origins,EN;independent identity invariance tested separately;not full P05',$precisionMode=>'Actual PHP/MySQL/HTTP low serialize_precision3 round-trip,idempotency and report binding controls plus real child worker;both origins;not full P05/deployment',$qualityMode=>'Literal quality/advice controls through executor/statelessHTTP/Store/savedHTTP/real child;both origins,EN;not full P05',default=>'Literal numeric predicates through executor/statelessHTTP/Store/savedHTTP/real child;both origins;not full P05/all numbers/UI/PDF/production'}])."\n";
}finally{
 if($oldPrecision!==false)ini_set('serialize_precision',$oldPrecision);
 if(is_resource($server)){proc_terminate($server);proc_close($server);}if(is_file($log))unlink($log);
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$p,$u]);
 if($sid){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;if(is_file($file))unlink($file);}$f->cleanup();if($oldPilot===false)putenv('AIVISIORY_PILOT_LIMITS');else putenv('AIVISIORY_PILOT_LIMITS='.$oldPilot);
}
