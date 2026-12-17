<?php
declare(strict_types=1);
require_once __DIR__.'/../support/DeclineSurfaceCases.php';
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;
function protocolHttpCheck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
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
 $post=function(array $data,bool $saved,string $lang,?string $requestKey=null,?string $literal=null)use($address,$p,$csrf,$sid,$log):array{
  $request=['project_id'=>$p,'csrf'=>$csrf,'service'=>'decline_detection','lang'=>$lang];
  if($saved)$request+=['report_kind'=>'service','data'=>$data,'request_key'=>$requestKey??bin2hex(random_bytes(16))];else $request['input']=$data;
  $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>$literal===null?json_encode($request,JSON_THROW_ON_ERROR):str_replace('"value":80','"value":'.$literal,json_encode($request,JSON_THROW_ON_ERROR)),'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/'.($saved?'local-reports':'local-analyze'),false,$context);if($raw===false)throw new RuntimeException('HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],json_decode($raw,true,64,JSON_THROW_ON_ERROR)];
 };
 // A missing session must be rejected before either endpoint can analyze or persist.
 foreach(['local-analyze','local-reports'] as $endpoint){
  $body=['project_id'=>$p,'csrf'=>$csrf,'service'=>'decline_detection','lang'=>'en','input'=>['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]]];
  if($endpoint==='local-reports'){$body['report_kind']='service';$body['data']=$body['input'];unset($body['input']);$body['request_key']=bin2hex(random_bytes(16));}
  $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nConnection: close\r\n",'content'=>json_encode($body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/'.$endpoint,false,$context);
  protocolHttpCheck(is_string($raw),'anonymous HTTP response');
  preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$match);
  protocolHttpCheck((int)($match[1]??0)===401,'anonymous '.$endpoint.' rejected');
 }
 // Positive control: the same cookie, project and payload can reach the real processor.
 $control=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
 [$controlStatus,$controlReply]=$post($control,false,'en');
 protocolHttpCheck($controlStatus===200&&($controlReply['result']['result']['metrics']['alerts']??null)===1,'authenticated positive control before CSRF/ACL negatives');
 // Send raw numeric tokens so the test client cannot round them before transmission.
 foreach(['80.000000000000001','1e-999','9007199254740990.1','1e999'] as $literal){
  foreach([false,true] as $saved){
   [$status,$reply]=$post($control,$saved,'en',null,$literal);
   protocolHttpCheck($status===422&&($reply['error']??null)==='HISTORY_PRECISION_LOSS','lossy number refused '.$literal);
  }
 }
 foreach(['8.000e1'=>1,'80.00000000000001'=>0,'0.0000001'=>1] as $literal=>$expected){
  [$status,$reply]=$post($control,false,'en',null,$literal);
  protocolHttpCheck($status===200&&($reply['result']['result']['metrics']['alerts']??null)===$expected,'exact threshold control '.$literal);
 }
 // Authenticated session with an invalid CSRF token must also fail closed.
 foreach(['local-analyze','local-reports'] as $endpoint){
  $payload=['project_id'=>$p,'csrf'=>str_repeat($csrf[0]==='0'?'1':'0',64),'service'=>'decline_detection','lang'=>'en'];
  $sample=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
  if($endpoint==='local-reports'){$payload+=['report_kind'=>'service','data'=>$sample,'request_key'=>bin2hex(random_bytes(16))];}
  else $payload['input']=$sample;
  $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>json_encode($payload,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/api/'.$endpoint,false,$context);
  protocolHttpCheck(is_string($raw),'invalid CSRF HTTP response');
  preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$match);
  protocolHttpCheck((int)($match[1]??0)===403,'invalid CSRF '.$endpoint.' denied');
 }
 // A forged CSRF must never create a report, even if the session is valid.
 $forgedCount=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=? AND project_id=?');
 $forgedCount->execute([$f->tenant,$p]);
 protocolHttpCheck((int)$forgedCount->fetchColumn()===0,'unauthenticated and forged requests create no reports');
 // A revoked project membership must deny analysis and saved reports at the HTTP boundary.
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$f->tenant,$p,$u]);
 try{
  foreach(['local-analyze','local-reports'] as $endpoint){
   $sample=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
   $payload=['project_id'=>$p,'csrf'=>$csrf,'service'=>'decline_detection','lang'=>'en'];
   if($endpoint==='local-reports')$payload+=['report_kind'=>'service','data'=>$sample,'request_key'=>bin2hex(random_bytes(16))];
   else $payload['input']=$sample;
   $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>json_encode($payload,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>10]]);
   $raw=file_get_contents('http://'.$address.'/aivisiory/api/'.$endpoint,false,$context);
   protocolHttpCheck(is_string($raw),'revoked project HTTP response');
   preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$match);
   protocolHttpCheck((int)($match[1]??0)===403,'revoked project '.$endpoint.' denied; status='.($match[1]??'none').' body='.substr((string)$raw,0,300));
  }
 }finally{$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$f->tenant,$p,$u]);}
 $forgedCount->execute([$f->tenant,$p]);
 protocolHttpCheck((int)$forgedCount->fetchColumn()===0,'revoked membership HTTP requests create no reports');
 [$controlStatus,$controlReply]=$post($control,false,'en');
 protocolHttpCheck($controlStatus===200&&($controlReply['result']['result']['metrics']['alerts']??null)===1,'same session recovers after membership restoration');
 $base=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];$cases=[];$bad=$base;$bad['_source_context']=['filters'=>['api_key'=>'not-a-real-key']];$cases[]=$bad;$bad=$base;$deep=['value'=>1];for($i=0;$i<17;$i++)$deep=['nested'=>$deep];$bad['_source_context']=['filters'=>$deep];$cases[]=$bad;$bad=$base;$bad['_source_context']=['property'=>str_repeat('x',1048577)];$cases[]=$bad;
 $count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');
 foreach(['en','ru','ua'] as $lang){
  foreach($cases as $data){$count->execute([$f->tenant]);$before=(int)$count->fetchColumn();foreach([false,true] as $saved){[$status,$reply]=$post($data,$saved,$lang);protocolHttpCheck($status===422,'same HTTP rejection '.($saved?'saved':'stateless').' status='.$status.' response='.substr(json_encode($reply,JSON_UNESCAPED_SLASHES),0,400).' server='.substr((string)file_get_contents($log),-1200));}$count->execute([$f->tenant]);protocolHttpCheck((int)$count->fetchColumn()===$before,'no invalid report');}
  [$status,$reply]=$post($base,false,$lang);protocolHttpCheck($status===200&&$reply['result']['result']['metrics']['alerts']===1,'stateless literal result');protocolHttpCheck($reply['billing_status']==='NOT_BILLABLE'&&$reply['charged_cents']===0,'no charge');
 }
 $daily=$base;
 $daily['content_context']=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 foreach(['en','ru','ua'] as $lang){
  $count->execute([$f->tenant]);$before=(int)$count->fetchColumn();
  foreach(declineInvalidDailyFields($daily) as $label=>[$invalid,$error]){
   foreach([false,true] as $saving){
    [$status,$reply]=$post($invalid,$saving,$lang);
    protocolHttpCheck($status===422&&($reply['error']??null)===($saving?$error:'INVALID_REQUEST'),'invalid daily field '.$lang.' '.$label.' '.($saving?'saved':'stateless'));
   }
  }
  $count->execute([$f->tenant]);protocolHttpCheck((int)$count->fetchColumn()===$before,'invalid daily fields do not persist');
  [$status,$reply]=$post($daily,false,$lang);
  $result=$reply['result']['result']??[];
  protocolHttpCheck($status===200&&($result['metrics']['alerts']??null)===1&&($result['alerts'][0]['change_percent']??null)==-20,'exact daily threshold after invalid fields');
 }
 // A report without analysis is distinct from a measured zero alert count.
 [$status,$reply]=$post([],false,'en');
 protocolHttpCheck($status===422&&($reply['error']??null)==='INVALID_REQUEST','stateless empty input rejected');
 [$status,$reply]=$post([],true,'en');
 $unmeasured=$reply['saved']['result']??[];
 protocolHttpCheck($status===201&&($unmeasured['status']??null)==='NEEDS_DATA','saved empty input requires data');
 protocolHttpCheck(($unmeasured['metrics']??null)===[]&&($unmeasured['recommendations']??null)===[],'saved empty input has no measurements');
 $zero=$daily;$zero['history'][0]['value']=0;$zero['history'][1]['value']=0;
 foreach([false,true] as $saving){
  [$status,$reply]=$post($zero,$saving,'en');
  $measured=$saving?($reply['saved']['result']??[]):($reply['result']['result']??[]);
  protocolHttpCheck($status===($saving?201:200),'zero observations accepted');
  protocolHttpCheck(($measured['metrics']['points_checked']??null)===2&&($measured['metrics']['alerts']??null)===0,'zero observed alerts are measured '.json_encode($measured['metrics']??null));
 }
 // Positive HTTP persistence must create exactly one report and never charge.
 $count->execute([$f->tenant]);$beforeValid=(int)$count->fetchColumn();
 [$savedStatus,$savedReply]=$post($base,true,'en');
 protocolHttpCheck(in_array($savedStatus,[200,201],true),'valid saved HTTP status='.$savedStatus.' body='.substr(json_encode($savedReply),0,350));
 protocolHttpCheck(isset($savedReply['report_id'])&&(int)$savedReply['report_id']>0,'valid HTTP report identifier');
 $count->execute([$f->tenant]);
 protocolHttpCheck((int)$count->fetchColumn()===$beforeValid+1,'valid saved HTTP creates exactly one report');
 protocolHttpCheck(($savedReply['charged_cents']??null)===0&&($savedReply['billing_status']??null)==='NOT_BILLABLE','local saved HTTP does not charge');
 // Verify the persisted report is actually readable through the ACL-aware store.
 require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
 $persisted=\AIVisiory\ServiceWorkbench\Store::get($db,$f->tenant,$u,$p,(int)$savedReply['report_id']);
 protocolHttpCheck(($persisted['result']['service']??null)==='decline_detection','HTTP saved report is readable from MySQL');
 protocolHttpCheck(($persisted['result']['metrics']['alerts']??null)===1,'HTTP saved result has expected numeric oracle');
 // An over-precise value must not bind to a report for a different number.
 $jobPost=static function(array $params,bool $lossy=false)use($address,$sid,$csrf,$p):array{
  $body=json_encode(['csrf'=>$csrf,'project_id'=>$p]+$params,JSON_THROW_ON_ERROR);
  if($lossy)$body=str_replace('"value":80','"value":80.000000000000001',$body);
  $http=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=$sid\r\nConnection: close\r\n",'content'=>$body,'ignore_errors'=>true,'timeout'=>10]]);
  $reply=file_get_contents('http://'.$address.'/aivisiory/api/offline-jobs',false,$http);
  preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0]??'',$match);
  return [(int)($match[1]??0),json_decode($reply,true,64,JSON_THROW_ON_ERROR)];
 };
 $direct='precision-'.bin2hex(random_bytes(8));$linked='report-'.$savedReply['report_id'];
 $jobStatus=$db->prepare('SELECT status FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=?');
 try{
  $bind=['action'=>'from_report','report_id'=>$savedReply['report_id'],'data'=>$base,'lang'=>'en'];
  [$status]=$jobPost($bind,true);
  protocolHttpCheck($status===422,'rounded report input accepted HTTP '.$status);
  $jobStatus->execute([$u,$p,$linked]);
  protocolHttpCheck($jobStatus->fetchColumn()===false,'lossy report job persisted');
  [$status,$body]=$jobPost($bind);
  protocolHttpCheck($status===200&&$body['job']['status']==='VALIDATED','exact report job rejected');
  [$status]=$jobPost(['action'=>'create','job_id'=>$direct,'service'=>'decline_detection']);
  protocolHttpCheck($status===201,'create test job');
  $enqueue=['action'=>'enqueue','job_id'=>$direct,'input'=>$base];
  [$status]=$jobPost($enqueue,true);
  protocolHttpCheck($status===422,'rounded queue input accepted HTTP '.$status);
  $jobStatus->execute([$u,$p,$direct]);
  protocolHttpCheck($jobStatus->fetchColumn()==='CREATED','lossy enqueue advanced job');
  [$status,$body]=$jobPost($enqueue);
  protocolHttpCheck($status===200&&$body['job']['status']==='VALIDATED','exact queue input rejected');
 }finally{
  surfaceClear($db,$u,$p,$direct);
  surfaceClear($db,$u,$p,$linked);
 }
 // Real HTTP GET must enforce the same report owner boundary as the persistence layer.
 $reportUrl='http://'.$address.'/aivisiory/api/local-reports?'.http_build_query(['project_id'=>$p,'report_kind'=>'service','report_id'=>(int)$savedReply['report_id']]);
 $readHttp=function(?string $cookie)use($reportUrl):array{
  $headers=["Connection: close"];if($cookie!==null)$headers[]="Cookie: PHPSESSID=".$cookie;
  $ctx=stream_context_create(['http'=>['method'=>'GET','header'=>$headers,'ignore_errors'=>true,'timeout'=>10]]);
  $raw=file_get_contents($reportUrl,false,$ctx);
  if(!is_string($raw))throw new RuntimeException('REPORT_HTTP_GET_FAILED');
  preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$m);
  return [(int)($m[1]??0),$raw];
 };
 [$getStatus,$getBody]=$readHttp($sid);
 protocolHttpCheck($getStatus===200,'saved report GET with owner session');
 $getRecord=json_decode($getBody,true,64,JSON_THROW_ON_ERROR);
 protocolHttpCheck(($getRecord['result']['metrics']['alerts']??null)===1,'HTTP GET report retains expected oracle');
 [$anonymousGetStatus]=$readHttp(null);
 protocolHttpCheck($anonymousGetStatus===401,'anonymous report GET denied');
 // Exported CSV must be authorized and contain the saved analysis, not an error page.
 $csvUrl=$reportUrl.'&format=csv';
 $csvContext=stream_context_create(['http'=>['method'=>'GET','header'=>["Connection: close","Cookie: PHPSESSID=".$sid],'ignore_errors'=>true,'timeout'=>10]]);
 $csvRaw=file_get_contents($csvUrl,false,$csvContext);
 preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$csvMatch);
 protocolHttpCheck(is_string($csvRaw)&&(int)($csvMatch[1]??0)===200,'authorized report CSV export');
 protocolHttpCheck(str_contains($csvRaw,'decline_detection'),'CSV contains the analyzed service');
 $csvAnonymous=stream_context_create(['http'=>['method'=>'GET','header'=>["Connection: close"],'ignore_errors'=>true,'timeout'=>10]]);
 $csvDenied=file_get_contents($csvUrl,false,$csvAnonymous);
 preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$csvDeniedMatch);
 protocolHttpCheck(is_string($csvDenied)&&(int)($csvDeniedMatch[1]??0)===401,'anonymous report CSV export denied');
 // PDF export must be a real PDF document and must enforce authentication.
 $pdfUrl=$reportUrl.'&format=pdf';
 $pdfContext=stream_context_create(['http'=>['method'=>'GET','header'=>["Connection: close","Cookie: PHPSESSID=".$sid],'ignore_errors'=>true,'timeout'=>15]]);
 $pdfRaw=file_get_contents($pdfUrl,false,$pdfContext);
 preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$pdfMatch);
 protocolHttpCheck(is_string($pdfRaw)&&(int)($pdfMatch[1]??0)===200,'authorized report PDF export');
 protocolHttpCheck(str_starts_with($pdfRaw,'%PDF-')&&str_contains(substr($pdfRaw,-2048),'%%EOF'),'PDF export has valid document markers');
 $pdfAnonymous=stream_context_create(['http'=>['method'=>'GET','header'=>["Connection: close"],'ignore_errors'=>true,'timeout'=>10]]);
 $pdfDenied=file_get_contents($pdfUrl,false,$pdfAnonymous);
 preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$pdfDeniedMatch);
 protocolHttpCheck(is_string($pdfDenied)&&(int)($pdfDeniedMatch[1]??0)===401,'anonymous report PDF export denied');
 // Use the authenticated export route for the content-specific P05 report.
 $pageUrl='https://example.test/p05-pdf';
 $content=$base+['content_context'=>['page_url'=>$pageUrl,'metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
 [$p05Status,$p05Reply]=$post($content,true,'en');
 protocolHttpCheck($p05Status===201&&($p05Reply['report_id']??0)>0,'P05 PDF fixture saved through HTTP');
 $p05PdfUrl='http://'.$address.'/aivisiory/api/local-reports?'.http_build_query(['project_id'=>$p,'report_kind'=>'service','report_id'=>$p05Reply['report_id'],'format'=>'pdf']);
 $pdfExpectations=[
  'en'=>['en','Change: -20%','authenticity is unverified'],
  'ru'=>['ru','Изменение: -20%','подлинность не проверена'],
  'ua'=>['uk','Зміна: -20%','справжність не перевірено'],
 ];
 foreach($pdfExpectations as $locale=>[$documentLanguage,$change,$disclaimer]){
  $export=file_get_contents($p05PdfUrl.'&lang='.$locale,false,$pdfContext);
  $headers=implode("\n",$http_response_header??[]);
  protocolHttpCheck(is_string($export)&&preg_match('~^HTTP/\\S+ 200\\b~',$headers)===1&&stripos($headers,'Content-Type: application/pdf')!==false,'P05 PDF HTTP response '.$locale);
  protocolHttpCheck(str_contains($export,'/Lang ('.$documentLanguage.')')&&str_contains($export,'/StructTreeRoot'),'P05 document language and structure '.$locale);
  $text=preg_replace('/\\s+/u',' ',PdfUnicodeText::extract($export));
  foreach([$pageUrl,'2026-01-01','2026-01-02','Europe/Kyiv',$change] as $expected){
   protocolHttpCheck(str_contains($text,$expected),'P05 PDF missing '.$expected.' for '.$locale);
  }
  protocolHttpCheck(str_contains(mb_strtolower($text),$disclaimer),'P05 PDF source limitation '.$locale);
  $expectedAdvice=match($locale){
   'ru'=>['Снижение показателя между','Проверьте исходную выгрузку','Повторно выгрузите','Повторите анализ','Сигналы описывают'],
   'ua'=>['Зниження показника між','Перевірте вихідне вивантаження','Повторно вивантажте','Повторіть аналіз','Сигнали описують'],
   default=>['Observed metric decline','Check the source export','Export the values','Repeat the analysis','Alerts describe a drop']
  };
  foreach($expectedAdvice as $phrase)protocolHttpCheck(str_contains($text,$phrase),'P05 PDF missing localized advice '.$locale.' '.$phrase);
  if($locale!=='en')protocolHttpCheck(!preg_match('/Observed metric decline|Check the source export|Export the values|Repeat the analysis|Alerts describe a drop/',$text),'English advice in '.$locale.' PDF');
 }
 // Existing saved report must become inaccessible immediately after membership revocation.
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$f->tenant,$p,$u]);
 try{
  [$revokedGetStatus]=$readHttp($sid);
  protocolHttpCheck(in_array($revokedGetStatus,[401,403],true),'revoked membership denies previously saved report GET');
  $revokedPdf=file_get_contents($pdfUrl,false,$pdfContext);
  preg_match('~HTTP/\\S+ (\\d+)~',$http_response_header[0]??'',$revokedPdfMatch);
  protocolHttpCheck(is_string($revokedPdf)&&in_array((int)($revokedPdfMatch[1]??0),[401,403],true),'revoked membership denies previously saved report PDF');
 }finally{$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$f->tenant,$p,$u]);}
 [$restoredGetStatus]=$readHttp($sid);
 protocolHttpCheck($restoredGetStatus===200,'saved report readable again after membership restoration');
 // Replaying the same request key must not insert another report or charge the customer.
 $replayKey=bin2hex(random_bytes(16));
 $count->execute([$f->tenant]);$beforeReplay=(int)$count->fetchColumn();
 [$firstStatus,$firstReply]=$post($base,true,'en',$replayKey);
 protocolHttpCheck($firstStatus===201&&($firstReply['replayed']??null)===false,'first keyed HTTP save creates report');
 [$replayStatus,$replayReply]=$post($base,true,'en',$replayKey);
 protocolHttpCheck($replayStatus===200&&($replayReply['replayed']??null)===true,'same keyed HTTP save replays');
 protocolHttpCheck(($firstReply['report_id']??null)===($replayReply['report_id']??null),'replay returns original report identifier');
 $count->execute([$f->tenant]);
 protocolHttpCheck((int)$count->fetchColumn()===$beforeReplay+1,'HTTP replay creates only one MySQL report');
 protocolHttpCheck(($replayReply['charged_cents']??null)===0&&($replayReply['billing_status']??null)==='NOT_BILLABLE','HTTP replay never charges');
 $changed=$base;$changed['history'][1]['value']=70;
 [$conflictStatus,$conflictReply]=$post($changed,true,'en',$replayKey);
 protocolHttpCheck($conflictStatus===409,'same key with changed input returns HTTP 409');
 $count->execute([$f->tenant]);
 protocolHttpCheck((int)$count->fetchColumn()===$beforeReplay+1,'idempotency conflict cannot create another report');






 echo json_encode(['status'=>'PASS','checks'=>$n,'localized_p05_pdf_profiles'=>count($pdfExpectations),'scope'=>'Real HTTP stateless and saved decline EN/RU/UA anonymous401, authenticated forged-CSRF403 and revoked-project403 with positive/recovery controls;size/depth/secret rejection and no invalid persistence;numeric/nocharge unchanged;P05 saved PDF language, structure, content and source limitation EN/RU/UA']).PHP_EOL;
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}if(is_file($log))unlink($log);$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);if($sid){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;if(is_file($file))unlink($file);}$f->cleanup();if($oldPilot===false)putenv('AIVISIORY_PILOT_LIMITS');else putenv('AIVISIORY_PILOT_LIMITS='.$oldPilot);
}
