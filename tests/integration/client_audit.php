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
function auditHttp(string $path,array $post=[],bool $auth=true):array {
 global $base,$sid;
 $opts=['follow_location'=>0,'ignore_errors'=>true,'timeout'=>8,'header'=>$auth?"Cookie: PHPSESSID=$sid\r\n":''];
 if($post){
  $opts['method']='POST';
  $opts['header'].="Content-Type: application/x-www-form-urlencoded\r\n";
  $opts['content']=http_build_query($post);
 }
 $body=file_get_contents($base.$path,false,stream_context_create(['http'=>$opts]));
 if($body===false)throw new RuntimeException('LOCAL_REQUEST_FAILED');
 return [(int)explode(' ',$http_response_header[0])[1],$body];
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
 $db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$t]);
 $f->cleanup();
}
echo implode("\n",$metrics)."\n";
echo "$checks checks, ".count($errors)." failures\n".implode("\n",$errors)."\n";
exit($errors?1:0);
