<?php
declare(strict_types=1);
// Run from the repository root on an isolated migrated MySQL database.
if(PHP_SAPI!=='cli')exit(1);
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
require_once 'src/Dashboard/UrlIntake.php';
require_once 'src/Dashboard/UrlFileParser.php';
use AIVisiory\Security\Security;
use AIVisiory\Dashboard\{UrlIntake,UrlFileParser};

foreach(['PageReportPipeline','PageCheckHistory','SeoJobQueue','PageCheckLimiter','ProjectTextSnapshotRepository','ProjectLinkSnapshotRepository'] as $module)require_once "src/Seo/$module.php";
use AIVisiory\Seo\{PageReportPipeline,PageCheckHistory,SeoJobQueue,PageCheckLimiter,ProjectTextSnapshotRepository,ProjectLinkSnapshotRepository};

$errors=[];$checks=0;
function checkAudit(bool $ok,string $label):void {
 global $errors,$checks;
 $checks++;
 if(!$ok)$errors[]=$label;
}
function rejectedAudit(callable $fn,string $expected):bool {
 try{$fn();}catch(Throwable $e){return $e->getMessage()===$expected;}
 return false;
}
function startAuditServer(bool $offline):array {
 $socket=stream_socket_server('tcp://127.0.0.1:0');
 $address=stream_socket_get_name($socket,false);
 fclose($socket);
 $env=getenv();
 $env['AIVISIORY_GOOGLE_REPORTS_CLIENT_ID']='1234-test.apps.googleusercontent.com';
 $env['AIVISIORY_PLATFORM_ENCRYPTION_KEY']=bin2hex(random_bytes(32));
 if($offline)$env['AIVISIORY_DSN']='intentionally-unavailable';
 $server=proc_open([PHP_BINARY,'-d','session.save_path='.session_save_path(),'-S',$address,'-t','public','scripts/dev_router.php'],[],$pipes,null,$env);
 if(!is_resource($server))throw new RuntimeException('SERVER_START_FAILED');
 for($i=0;$i<100;$i++){
  $probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);
  if($probe){fclose($probe);return [$server,'http://'.$address.'/aivisiory/'];}
  usleep(30000);
 }
 proc_terminate($server);proc_close($server);
 throw new RuntimeException('SERVER_NOT_READY');
}
function auditHttp(string $path,array $post=[],bool $auth=true,bool $panel=false,bool $jsonBody=false):array {
 global $base,$sid;
 $opts=['follow_location'=>0,'ignore_errors'=>true,'timeout'=>8,'header'=>$auth?"Cookie: PHPSESSID=$sid\r\n":''];
 if($panel)$opts['header'].="X-PageSpeed-Panel: 1\r\n";
 if($post){
  $opts['method']='POST';
  $opts['header'].=$jsonBody?"Content-Type: application/json\r\n":"Content-Type: application/x-www-form-urlencoded\r\n";
  $opts['content']=$jsonBody?json_encode($post,JSON_THROW_ON_ERROR):http_build_query($post);
 }
 $body=file_get_contents($base.$path,false,stream_context_create(['http'=>$opts]));
 if($body===false)throw new RuntimeException('LOCAL_REQUEST_FAILED');
 return [(int)explode(' ',$http_response_header[0])[1],$body,$http_response_header];
}
$f=new LargeDatasetFixture();$db=$f->db;$u=$f->user;$t=$f->tenant;
$p=$f->projects[0];$server=null;$sid=null;$file=tempnam(sys_get_temp_dir(),'urls');
try{
 for($i=1;$i<=22;$i++){
  $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,"site$i.test"]);
  $id=(int)$db->lastInsertId();$f->projects[]=$id;
  $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$id,$u]);
 }
 $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$id]);
 $revoked=$f->projects[22];
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=?')->execute([$revoked]);
 session_start(Security::sessionOptions(false));$sid=session_id();$token=bin2hex(random_bytes(32));
 $_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$token];
 session_write_close();
 [$server,$base]=startAuditServer(false);
 $connections=static fn()=>(int)$db->query("SHOW GLOBAL STATUS LIKE 'Connections'")->fetchColumn(1);
 foreach(['dashboard','seo-preview','project-seo-comparison'] as $path){
  $before=$connections();
  [$status,$html]=auditHttp($path.'?project_id='.$p);
  $delta=$connections()-$before;
  $metrics[]=$path.' connections '.$delta;
  // This counter is server-wide. Enforce it only when the runner has exclusive use.
  if(getenv('AIVISIORY_EXCLUSIVE_MYSQL')==='1')checkAudit($delta===1,$path.' connection count');
  checkAudit($status===200,$path.' status '.$status);
  if($path==='project-seo-comparison')checkAudit(str_contains($html,'value="'.$p.'" selected>large.example'),'selected oldest project');
 }
 foreach([$id,$revoked] as $denied){
  checkAudit(auditHttp('project-seo-comparison?project_id='.$denied)[0]===404,'no silent switch '.$denied);
 }
 checkAudit(auditHttp('project-seo-comparison?project_id[]=1')[0]===400,'invalid project selection');
 [$status,$html]=auditHttp('analysis-workspace');
 checkAudit($status===200&&!str_contains($html,'site22.test'),'exclude archived project');
 checkAudit(auditHttp('analysis-workspace?project_id='.$id)[0]===403,'deny archived workspace');
 $body=['project_id'=>$id,'csrf'=>$token,'urls'=>'/one','mode'=>'save'];
 checkAudit(auditHttp('url-intake',$body)[0]===403,'archived URL save');
 checkAudit(auditHttp('url-intake',['mode'=>'preview']+$body)[0]===403,'archived URL preview');
 checkAudit(rejectedAudit(fn()=>UrlIntake::store($db,$t,$u,$id,['https://site22.test/two']),'FORBIDDEN'),'archive between preview and save');
 checkAudit((int)$db->query("SELECT COUNT(*) FROM project_urls WHERE project_id=$id")->fetchColumn()===0,'no archived writes');
 checkAudit(auditHttp('url-intake',['project_id'=>$p,'csrf'=>'invalid']+$body)[0]===403,'CSRF');
 foreach([1,0] as $expected){
  [$status,$json]=auditHttp('url-intake',['project_id'=>$p]+$body);
  checkAudit($status===200&&json_decode($json,true)['saved_count']===$expected,'idempotent save');
 }
 if((int)$db->query("SELECT COUNT(*) FROM seo_jobs WHERE status IN ('queued','running')")->fetchColumn())throw new RuntimeException('IDLE_DISPOSABLE_SEO_QUEUE_REQUIRED');
 $url=(int)$db->query("SELECT id FROM project_urls WHERE project_id=$p")->fetchColumn();
 $psi='analysis-workspace?psi=1&project_id='.$p.'&lang=ru';
 $secret=bin2hex(random_bytes(22));
 $saveKey=['action'=>'save','page'=>$url,'key'=>$secret,'csrf'=>$token];
 checkAudit(auditHttp($psi,['csrf'=>'bad']+$saveKey)[0]===403,'PageSpeed CSRF');
 checkAudit(auditHttp($psi,$saveKey)[0]===303,'PageSpeed save');
 foreach(['ru','uk','en'] as $locale){
  [$status,$screen]=auditHttp('analysis-workspace?project_id='.$p.'&url_id='.$url.'&focus_service=pagespeed&lang='.$locale);
  checkAudit($status===200&&str_contains($screen,'id="psi-run"')&&str_contains($screen,'id="pagespeed-connect"')
   &&!str_contains($screen,$secret),'PageSpeed private panel '.$locale);
  checkAudit(str_contains($screen,'id="client-launch"')&&str_contains($screen,'/client-launch.js?v='),'Local batch panel '.$locale);
 }
 checkAudit(auditHttp($psi,['csrf'=>$token,'page'=>$url,'action'=>'remove'])[0]===303,'PageSpeed remove');
 checkAudit(!str_contains(auditHttp('analysis-workspace?project_id='.$p)[1],'id="psi-run"'),'PageSpeed disconnected');
 $google='analysis-workspace?google=1&project_id='.$p.'&url_id='.$url;
 foreach(['ru','uk','en'] as $locale){
  [$status,$screen]=auditHttp($google.'&lang='.$locale);
  checkAudit($status===200&&str_contains($screen,'id="ga4"')&&str_contains($screen,'id="gsc"')&&str_contains($screen,'id="merchant"')
    &&str_contains($screen,'id="pagespeed-connect"')&&str_contains($screen,'name="key"'),'Same Google screen '.$locale.' '.$status);
 }
 $fragment=$google.'&lang=ru&psi=1';
 checkAudit(auditHttp($fragment,['csrf'=>'bad']+$saveKey,true,true)[0]===403,'Google PageSpeed CSRF');
 [$status,$panel]=auditHttp($fragment,$saveKey,true,true);
 checkAudit($status===200&&str_contains($panel,'id="psi-run"')&&!str_contains($panel,'id="ga4"')&&!str_contains($panel,$secret),'Inline save '.$status);
 [$status,$panel]=auditHttp($fragment,[],true,true);
 checkAudit($status===200&&str_contains($panel,'id="psi-target"')&&str_contains($panel,'/one'),'Refresh selected PageSpeed URL');
 [$status,$panel]=auditHttp($fragment,['action'=>'remove','csrf'=>$token,'page'=>$url],true,true);
 checkAudit($status===200&&!str_contains($panel,'id="psi-run"'),'Inline removal');
 $post=['project_id'=>$p,'csrf'=>$token,'url_id'=>$url,'url_ids'=>json_encode([$url,$url])];
 checkAudit(auditHttp('page-check-enqueue',['url_id'=>0]+$post)[0]===422,'invalid single ID');
 foreach([['bad'],json_encode((object)[0=>$url]),'[]','[true]'] as $bad){
  checkAudit(auditHttp('seo-batch-enqueue',['url_ids'=>$bad]+$post)[0]===422,'invalid batch '.json_encode($bad));
 }
 foreach(['page-check-enqueue','seo-batch-enqueue'] as $path){
  checkAudit(auditHttp($path,['csrf'=>'invalid']+$post)[0]===403,$path.' CSRF');
  $before=$connections();
  [$status,$json]=auditHttp($path,$post);
  $delta=$connections()-$before;
  $metrics[]=$path.' connections '.$delta;
  if(getenv('AIVISIORY_EXCLUSIVE_MYSQL')==='1')checkAudit($delta===1,$path.' connection count');
  $data=json_decode($json,true);
  if($path==='page-check-enqueue'){
   $job=$data['job_id']??0;
   checkAudit($status===202&&$job>0,'single enqueue');
  }else checkAudit($status===207&&count($data['results'])===1&&$data['results'][0]['job_id']===$job,'batch deduplication');
 }
 $report=PageReportPipeline::analyze('<html><title>Test</title><body>Test</body></html>','https://large.example/one');
 $saved=PageCheckHistory::save($db,$t,$p,$url,$u,$report);
 $history=fn()=>$db->query("SELECT id,report_json FROM seo_page_checks WHERE project_id=$p")->fetchAll();
 $original=$history();
 checkAudit(count($original)===1&&(int)$original[0]['id']===$saved,'initial report');
 $db->exec("UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=$p");
 foreach(['page-check','page-check-enqueue','seo-batch-enqueue'] as $path)checkAudit(auditHttp($path,$post)[0]===403,$path.' archived');
 checkAudit(rejectedAudit(fn()=>SeoJobQueue::enqueue($db,$t,$p,$url,$u),'FORBIDDEN'),'archive before deduplication');
 checkAudit(rejectedAudit(fn()=>SeoJobQueue::enqueueLimited($db,$t,$p,$url,$u),'FORBIDDEN'),'archive before quota');
 checkAudit(SeoJobQueue::claim($db,bin2hex(random_bytes(32)))===null,'archive before claim');
 checkAudit(rejectedAudit(fn()=>PageCheckHistory::save($db,$t,$p,$url,$u,$report),'FORBIDDEN'),'archive during analysis');
 checkAudit(rejectedAudit(fn()=>ProjectTextSnapshotRepository::storeAnalyzedText($db,$t,$p,$u,$url,$report,'Test'),'SNAPSHOT_WRITE_FORBIDDEN_OR_UNCHANGED'),'archived text');
 checkAudit(rejectedAudit(fn()=>ProjectLinkSnapshotRepository::store($db,$t,$p,$u,$url,$report,[],$saved),'LINK_SNAPSHOT_WRITE_NOT_CONFIRMED'),'archived links');
 $db->exec("UPDATE projects SET archived_at=NULL WHERE id=$p");
 checkAudit($history()===$original,'preserve original history');
 $claimed=SeoJobQueue::claim($db,bin2hex(random_bytes(32)));
 checkAudit((int)($claimed['id']??0)===$job&&(int)$claimed['attempts']===1,'resume after restore');
 foreach(["/a\xff",'https://-bad.large.example/test','https://x..large.example/test'] as $bad){
  checkAudit(!UrlIntake::preview([$bad],'large.example')['count'],'invalid URL '.bin2hex($bad));
 }
 foreach(["\n","\r","\r\n"] as $end){
  $txt=str_repeat('/ok'.$end,1000);
  file_put_contents($file,$txt);
  try{$rows=UrlFileParser::parse($file,'txt');}catch(InvalidArgumentException $e){$rows=[];}
  checkAudit(count($rows)===1000,'1000 TXT rows '.bin2hex($end));
  file_put_contents($file,$txt.'/one-more');
  checkAudit(rejectedAudit(fn()=>UrlFileParser::parse($file,'txt'),'TOO_MANY_URLS'),'TXT limit');
  checkAudit(auditHttp('url-intake',['project_id'=>$p,'mode'=>'preview','urls'=>$txt]+$body)[0]===200,'1000 textarea rows');
 }
 checkAudit(rejectedAudit(fn()=>UrlFileParser::textRows(str_repeat("/a\n",500000)),'TOO_MANY_URLS'),'bounded oversized list');
 checkAudit(UrlFileParser::textRows("a\n\nb\n")===['a','','b'],'preserve internal line positions');
 $target=$db->query("SELECT url FROM project_urls WHERE id=$url")->fetchColumn();
 foreach(['page_seo','technical_seo','metadata','content','geo_readiness','mobile','schema','images','internal_links','broken_links','indexability','robots_sitemap'] as $mode){
  $payload=['csrf'=>$token,'project_id'=>$p,'url_id'=>$url,'report_kind'=>'service','service'=>$mode,'request_key'=>bin2hex(random_bytes(16)),
    'lang'=>'ru','data'=>['html'=>'<html><body><h1>Tea</h1></body></html>']];
  $firstId=null;
  foreach([201,200] as $expected){
   [$status,$body]=auditHttp('api/local-reports',$payload,true,false,true);
   $data=json_decode($body,true);$result=$data['saved']['result']??[];
   $firstId??=$data['report_id']??null;
   checkAudit(is_int($firstId)&&$firstId>0&&($data['saved']['id']??null)===$firstId
    &&($data['report_id']??null)===$firstId&&($data['saved']['page_url']??null)===$target
    &&(int)($data['saved']['url_id']??0)===$url,'Saved page identity '.$mode.' '.$expected);
   if($mode==='page_seo'){$baseline=$data['saved'];$seoPayload=$payload;}
   checkAudit($status===$expected&&($result['url']??null)===$target&&$result['service']===$mode&&$result['project_id']===$p
    &&$result['status']==='PARTIAL'&&$result['billing_status']==='NOT_BILLABLE'&&$data['charged_cents']===0
    &&$data['replayed']===($expected===200),'HTML batch '.$mode.' '.$expected.' got '.$status);
  }
 }
 checkAudit((int)$db->query("SELECT COUNT(*) FROM service_runs WHERE project_id=$p")->fetchColumn()===12,'One report per mode');
 // Verify the change by reading both stored reports after an independent rerun.
 $seoPayload['request_key']=bin2hex(random_bytes(16));
 $seoPayload['data']['html']='<html><head><title>Tea</title></head><body><h1>Tea</h1></body></html>';
 checkAudit(auditHttp('api/local-reports',['csrf'=>'invalid']+$seoPayload,true,false,true)[0]===403,'Reject rerun without CSRF');
 [$status,$body]=auditHttp('api/local-reports',$seoPayload,true,false,true);
 $rerun=json_decode($body,true,128,JSON_THROW_ON_ERROR);
 checkAudit($status===201&&$rerun['report_id']!==$baseline['id']&&$rerun['charged_cents']===0,'Separate free rerun');
 foreach([[$baseline,'ISSUE'],[$rerun['saved'],'PASS']] as [$report,$expected]){
  $query='api/local-reports?report_kind=service&report_id='.$report['id'].'&project_id=';
  [$status,$body]=auditHttp($query.$p);
  $record=json_decode($body,true,128,JSON_THROW_ON_ERROR);
  $storedChecks=array_column($record['result']['checks']??[],null,'code');
  checkAudit($status===200&&$record['page_url']===$target&&$record['result']===$report['result']
   &&($storedChecks['MISSING_TITLE']['status']??null)===$expected,'Title history '.$expected);
  checkAudit(auditHttp($query.$f->projects[1])[0]===404,'No cross-project read '.$expected);
 }
 foreach(['','&projects_only=1'] as $suffix){
  $menuPath='dashboard?project_menu=1&lang=ru&project_id='.$p.$suffix;
  [$status,$response,$headers]=auditHttp($menuPath,[],false);
  checkAudit($status===401&&$response==='{"error":true}'&&!preg_grep('/^location:/i',$headers),'anonymous project menu');
  checkAudit(auditHttp($menuPath)[0]===200,'authorized project menu');
 }
 $public='https://rival.example/catalog/parts/';
 $postPublic=static fn($value,$csrf)=>auditHttp('project-create',['public_url'=>$value,'csrf'=>$csrf,'lang'=>'uk']);
 checkAudit($postPublic($public,'invalid')[0]===403,'public URL CSRF');
 foreach(['http://bad.example/','https://127.0.0.1/','https://test.internal/','https://u:p@bad.example/','https://bad.example/?key=private','https://bad.example/#private','https://bad.example:8443/',['bad']] as $bad)
  checkAudit($postPublic($bad,$token)[0]===422,'invalid public URL');
 foreach(['site21.test','site22.test'] as $blocked)
  checkAudit($postPublic("https://$blocked/new/",$token)[0]===403,'public URL cannot revive '.$blocked);
 [$status,,$headers]=$postPublic($public,$token);
 $location=implode("\n",$headers);
 checkAudit($status===303&&preg_match('~Location: /aivisiory/(analysis-workspace\?project_id=(\d+)&url_id=(\d+)&lang=uk&focus_service=page_seo)#check-page~i',$location,$m)===1,'public page redirect');
 if(isset($m[1])){
  $peer=(int)$m[2];$f->projects[]=$peer;
  checkAudit($peer!==$p&&$peer>0,'isolated competitor');
  foreach(['ru'=>'Проверить страницу конкурента','uk'=>'Перевірити сторінку конкурента','en'=>'Check a competitor page'] as $locale=>$text){
   [$status,$screen]=auditHttp(str_replace('lang=uk','lang='.$locale,$m[1]));
   checkAudit($status===200&&str_contains($screen,$text)&&str_contains($screen,'id="selected-url">'.$public.'</p>')&&str_contains($screen,'id="check-with-batch"'),'public URL selected '.$locale);
  }
  checkAudit(in_array('Location: /aivisiory/'.$m[1].'#check-page',$postPublic($public,$token)[2],true),'public page replay');
  checkAudit($postPublic('https://rival.example/',$token)[0]===303,'public homepage');
  $q=$db->prepare('SELECT url FROM project_urls WHERE tenant_id=? AND project_id=? ORDER BY id');
  $q->execute([$t,$peer]);checkAudit($q->fetchAll(PDO::FETCH_COLUMN)===['https://rival.example/',$public],'only two pages');
  checkAudit(auditHttp('analysis-workspace?project_id='.$p.'&url_id='.$m[3])[0]!==200,'cross-project binding');
 }
 proc_terminate($server);proc_close($server);
 [$server,$base]=startAuditServer(true);
 foreach(['dashboard','seo-preview','project-seo-comparison','ai-demo','account/admin'] as $path){
  checkAudit(auditHttp($path)[0]===503,'database failure '.$path);
  checkAudit(auditHttp($path,[],false)[0]===303,'anonymous '.$path);
 }
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 if($sid){session_id($sid);session_start(Security::sessionOptions(false));session_destroy();}
 unlink($file);
 if(isset($url)&&$url>0)foreach(PageCheckLimiter::dimensions($t,$u,$url,time()) as $d){
  $db->prepare('DELETE FROM seo_check_limits WHERE scope_key=?')->execute([$d['key']]);
 }
 foreach(['service_alerts','service_runs','seo_jobs','seo_page_checks','seo_page_text_snapshots','seo_page_link_snapshots'] as $table){
  $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
 }
 $db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$t]);
 $f->cleanup();
}
echo implode("\n",$metrics)."\n";
echo "$checks checks, ".count($errors)." failures\n".implode("\n",$errors)."\n";
exit($errors?1:0);
