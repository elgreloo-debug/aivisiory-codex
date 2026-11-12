<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImportText.php';
use AIVisiory\Security\Security;
use AIVisiory\ServiceWorkbench\BatchImportText as T;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$dir=sys_get_temp_dir().'/batch-http-'.bin2hex(random_bytes(8));mkdir($dir,0700);$process=null;$n=0;
function bh(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function bhSession(string $dir,int $t,int $u):array{
 ini_set('session.save_path',$dir);session_id('');session_start(Security::sessionOptions(false));$_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];$v=[session_id(),$_SESSION['csrf']];session_write_close();return $v;
}
function bhRequest(string $base,string $cookie,string $method,array|string $data,string $type='application/json'):array{
 $headers=['Cookie: PHPSESSID='.$cookie,'Connection: close'];$o=['method'=>$method,'ignore_errors'=>true,'timeout'=>15];
 if($method==='POST'){$headers[]='Content-Type: '.$type;$o['content']=is_array($data)?json_encode($data,JSON_THROW_ON_ERROR):$data;$url=$base;}else $url=$base.'?'.http_build_query(is_array($data)?$data:[]);
 $o['header']=implode("\r\n",$headers);$raw=file_get_contents($url,false,stream_context_create(['http'=>$o]));$code=0;foreach($http_response_header??[] as $line)if(preg_match('~^HTTP/\S+ (\d+)~',$line,$m))$code=(int)$m[1];return [$code,json_decode($raw?:'null',true),$http_response_header??[]];
}
function bhError(array $response,int $status,string $code,string $lang):void{
 [$s,$body]=$response;bh($s===$status&&($body['error']??null)===$code,'HTTP status/code '.$code.' '.$lang);
 bh(($body['language']??null)===T::locale($lang)&&($body['message']??null)===T::message($code,$lang),'localized response '.$code.' '.$lang);
}
try{
 [$owner,$csrf]=bhSession($dir,$f->tenant,$f->user);[$other,$otherCsrf]=bhSession($dir,$f->tenant,$f->other);
 $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$socket)throw new RuntimeException('HTTP_TEST_PORT');$address=stream_socket_get_name($socket,false);fclose($socket);
 $process=proc_open(['php','-d','session.save_path='.$dir,'-d','zend.exception_ignore_args=1','-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$dir.'/server.log','w'],2=>['file',$dir.'/server.log','a']],$pipes,dirname(__DIR__,2));if(!is_resource($process))throw new RuntimeException('HTTP_TEST_SERVER');
 for($i=0;$i<50;$i++){if($probe=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1)){fclose($probe);break;}usleep(100000);}
 $base='http://'.$address.'/aivisiory/api/batch-imports';$p=$f->projects[0];$meta=['start'=>'2026-10-01','end'=>'2026-10-31'];
 foreach(['en','ru','uk','ua'] as $lang){
  $url=$base.'?lang='.$lang;$common=['project_id'=>$p,'csrf'=>$csrf,'lang'=>$lang];
  bhError(bhRequest($base,'','GET',['lang'=>$lang,'project_id'=>$p]),401,'UNAUTHENTICATED',$lang);
  bhError(bhRequest($base,$owner,'PUT',['lang'=>$lang]),405,'METHOD_NOT_ALLOWED',$lang);
  bhError(bhRequest($url,$owner,'POST','{broken'),422,'INVALID_JSON',$lang);
  bhError(bhRequest($url,$owner,'POST','{}','text/plain'),415,'UNSUPPORTED_CONTENT_TYPE',$lang);
  bhError(bhRequest($url,$owner,'POST',str_repeat('x',600001)),413,'REQUEST_TOO_LARGE',$lang);
  bhError(bhRequest($base,$owner,'POST',array_replace($common,['csrf'=>str_repeat('0',64),'action'=>'cancel','id'=>str_repeat('a',32)])),403,'FORBIDDEN',$lang);
  $create=$common+['action'=>'create','service'=>'gsc','metadata'=>$meta,'request_key'=>bin2hex(random_bytes(16))];
  bhError(bhRequest($base,$owner,'POST',$create+['unexpected'=>'PRIVATE_SENTINEL']),422,'UNKNOWN_IMPORT_FIELD',$lang);
  [$status,$state]=bhRequest($base,$owner,'POST',$create);bh($status===200&&$state['state']==='OPEN','valid create '.$lang);$id=$state['id'];
  [$status,$again]=bhRequest($base,$owner,'POST',$create);bh($status===200&&$again['id']===$id&&$again['replayed'],'idempotent create '.$lang);
  bhError(bhRequest($base,$owner,'POST',array_replace($create,['metadata'=>array_replace($meta,['end'=>'2026-10-30'])])),409,'IMPORT_REPLAY_CONFLICT',$lang);
  foreach(['inspect','append','finish','cancel','delete_completed'] as $action)bhError(bhRequest($base,$owner,'POST',$common+['action'=>$action,'unexpected'=>true]),422,'UNKNOWN_IMPORT_FIELD',$lang);
  bhError(bhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'lang'=>$lang,'unexpected'=>true]),422,'UNKNOWN_IMPORT_FIELD',$lang);
  bhError(bhRequest($base,$other,'GET',['project_id'=>$p,'id'=>$id,'lang'=>$lang]),404,'NOT_FOUND',$lang);
  bhError(bhRequest($base,$owner,'GET',['project_id'=>$f->projects[1],'id'=>$id,'lang'=>$lang]),404,'NOT_FOUND',$lang);
  [$status,$state]=bhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'lang'=>$lang]);bh($status===200&&$state['rows']===0&&$state['next_sequence']===0,'negative requests preserve import '.$lang);
  $rows=[['date'=>'2026-10-20','query'=>'audit','url'=>'https://example.org/a','clicks'=>3,'impressions'=>10,'position'=>5]];
  $append=$common+['action'=>'append','id'=>$id,'sequence'=>0,'payload'=>['rows'=>$rows]];
  [$status,$state]=bhRequest($base,$owner,'POST',$append);bh($status===200&&$state['rows']===1,'append '.$lang);
  [$status,$state]=bhRequest($base,$owner,'POST',$append);bh($status===200&&$state['rows']===1&&$state['replayed'],'append replay '.$lang);
  bhError(bhRequest($base,$owner,'POST',array_replace($append,['sequence'=>2])),409,'IMPORT_SEQUENCE_CONFLICT',$lang);
  [$status,$state]=bhRequest($base,$owner,'POST',$common+['action'=>'cancel','id'=>$id]);bh($status===200&&$state['state']==='CANCELLED','cancel '.$lang);
 }
 $q=$db->prepare('SELECT COUNT(*) FROM service_import_sessions WHERE tenant_id=?');$q->execute([$f->tenant]);bh((int)$q->fetchColumn()===4,'unknown-field creates made no extra sessions');
 // Wait for an actual blocked MySQL statement, then probe the same session lock.
 $db->beginTransaction();$db->prepare('SELECT revoked_at FROM tenant_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE')->execute([$f->tenant,$f->user]);
 $pending=stream_socket_client('tcp://'.$address,$errno,$errstr,5);if(!$pending)throw new RuntimeException('PENDING_HTTP_SOCKET');stream_set_timeout($pending,15);
 $body=json_encode(['project_id'=>$p,'csrf'=>$csrf,'lang'=>'en','action'=>'create','service'=>'gsc','metadata'=>$meta,'request_key'=>bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR);
 fwrite($pending,"POST /aivisiory/api/batch-imports HTTP/1.1\r\nHost: localhost\r\nCookie: PHPSESSID=$owner\r\nContent-Type: application/json\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n".$body);
 $waiting=false;for($i=0;$i<60;$i++){$waiting=(int)$db->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND INFO LIKE 'SELECT revoked_at FROM tenant_memberships%FOR UPDATE'")->fetchColumn()>0;if($waiting)break;usleep(50000);}
 bh($waiting,'request reached blocked protected write');$handle=fopen($dir.'/sess_'.$owner,'r+');$unlocked=flock($handle,LOCK_EX|LOCK_NB);if($unlocked)flock($handle,LOCK_UN);fclose($handle);bh($unlocked,'session released while import waits for MySQL');
 $db->rollBack();$response=stream_get_contents($pending);fclose($pending);$state=json_decode(explode("\r\n\r\n",$response,2)[1]??'',true);bh(str_contains($response,'200 OK')&&($state['state']??null)==='OPEN','blocked request safely resumes');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Real local HTTP/session/MySQL: EN/RU/UA errors, strict fields, CSRF, isolation, append/replay/cancel; no external calls']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();
 if(is_resource($process)){proc_terminate($process);proc_close($process);}
 $db->prepare('DELETE FROM service_import_sessions WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);
}
