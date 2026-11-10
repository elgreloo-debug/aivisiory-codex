<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/LargeDatasetText.php';
use AIVisiory\Security\Security;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];$dir=sys_get_temp_dir().'/large-http-'.bin2hex(random_bytes(8));mkdir($dir,0700);$process=null;$n=0;putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
function lh(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException($label);}
function lhSession(string $dir,int $t,int $u):array{
 ini_set('session.save_path',$dir);session_id('');session_start(Security::sessionOptions(false));$_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];$r=[session_id(),$_SESSION['csrf']];session_write_close();return $r;
}
function lhRequest(string $base,string $cookie,string $method,array|string $data):array{
 $headers=['Cookie: PHPSESSID='.$cookie,'Connection: close'];$options=['method'=>$method,'ignore_errors'=>true,'timeout'=>30];
 if($method==='POST'){$headers[]='Content-Type: application/json';$options['content']=is_array($data)?json_encode($data,JSON_THROW_ON_ERROR):$data;$url=$base;}
 else $url=$base.'?'.http_build_query(is_array($data)?$data:[]);
 $options['header']=implode("\r\n",$headers);$body=file_get_contents($url,false,stream_context_create(['http'=>$options]));$status=0;foreach($http_response_header??[] as $line)if(preg_match('~^HTTP/\S+ (\d+)~',$line,$m))$status=(int)$m[1];return [$status,json_decode($body?:'null',true)];
}
try{
 [$owner,$csrf]=lhSession($dir,$t,$u);[$other,$otherCsrf]=lhSession($dir,$t,$f->other);$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$socket)throw new RuntimeException('HTTP_TEST_PORT');$address=stream_socket_get_name($socket,false);fclose($socket);
 $process=proc_open(['php','-d','session.save_path='.$dir,'-d','zend.exception_ignore_args=1','-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$dir.'/server.log','w'],2=>['file',$dir.'/server.log','a']],$pipes,dirname(__DIR__,2));if(!is_resource($process))throw new RuntimeException('HTTP_TEST_SERVER');
 for($i=0;$i<50;$i++){if($probe=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1)){fclose($probe);break;}usleep(100000);}$base='http://'.$address.'/aivisiory/api/large-datasets';
 [$code]=lhRequest($base,'','GET',['project_id'=>$p,'action'=>'status','id'=>str_repeat('a',32)]);lh($code===401,'unauthenticated denied');
 $create=['project_id'=>$p,'csrf'=>$csrf,'action'=>'create','service'=>'gsc','metadata'=>['start'=>'2026-10-01','end'=>'2026-10-31'],'source_sha256'=>str_repeat('a',64),'request_key'=>bin2hex(random_bytes(16))];
 [$code]=lhRequest($base,$owner,'POST',array_replace($create,['csrf'=>str_repeat('0',64)]));lh($code===403,'CSRF denied');
 [$code,$s]=lhRequest($base,$owner,'POST',$create);lh($code===200&&$s['state']==='OPEN','authenticated create');$id=$s['id'];$common=['project_id'=>$p,'csrf'=>$csrf,'id'=>$id];
 $rows=[['date'=>'2026-10-20','query'=>'audit','url'=>'https://example.org/a','clicks'=>3,'impressions'=>10,'position'=>5]];
 [$code,$s]=lhRequest($base,$owner,'POST',$common+['action'=>'append','sequence'=>0,'rows'=>$rows]);lh($code===200&&$s['rows']===1,'HTTP append');
 [$code,$s]=lhRequest($base,$owner,'POST',$common+['action'=>'append','sequence'=>0,'rows'=>$rows]);lh($code===200&&$s['replayed'],'HTTP idempotent replay');
 $csv="date,query,url,clicks,impressions,position\n2026-10-20,audit,https://example.org/a,3,10,5\n";
 [$code,$s]=lhRequest($base,$owner,'POST',$common+['action'=>'append','sequence'=>0,'csv'=>$csv]);lh($code===409,'CSV float versus JSON integer representation cannot change committed chunk');
 [$code]=lhRequest($base,$owner,'POST',$common+['action'=>'append','sequence'=>1,'csv'=>$csv,'rows'=>$rows]);lh($code===422,'ambiguous CSV and rows rejected');
 [$code]=lhRequest($base,$owner,'POST',$common+['action'=>'append','sequence'=>1,'csv'=>"date,password\n2026-10-20,PRIVATE_SENTINEL\n"]);lh($code===422,'unknown CSV fields rejected');
 [$code,$s]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'status']);lh($code===200&&$s['rows']===1&&$s['next_sequence']===1,'invalid CSV preserves rows and sequence');
 [$code]=lhRequest($base,$other,'POST',['project_id'=>$p,'csrf'=>$otherCsrf??'','id'=>$id,'action'=>'append','sequence'=>1,'csv'=>$csv]);lh(in_array($code,[403,404],true),'CSV append enforces identity or CSRF');
 [$code]=lhRequest($base,$owner,'POST',$common+['action'=>'finish','rows'=>2,'chunks'=>1,'source_sha256'=>str_repeat('a',64)]);lh($code===409,'mismatched completion denied');
 [$code]=lhRequest($base,$owner,'POST',$common+['action'=>'finish','rows'=>1,'chunks'=>1,'source_sha256'=>str_repeat('a',64)]);lh($code===200,'HTTP completion');
 [$code,$s]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'summary']);lh($code===200&&$s['metrics']['clicks']===3&&!$s['independently_verified'],'HTTP exact summary and scope');
 [$code,$s]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'groups','dimension'=>'query']);lh($code===200&&$s['items'][0]['clicks']==='3','HTTP exact grouped decimals');
 [$code,$s]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'factors']);lh($code===200&&$s['factors']['K01']['evidence']['impressions']===10,'HTTP whole-source factors');
 [$code,$s]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'rows','limit'=>1]);lh($code===200&&$s['rows'][0]['query']==='audit'&&!$s['has_more'],'HTTP retained rows');
 [$code]=lhRequest($base,$other,'GET',['project_id'=>$p,'id'=>$id,'action'=>'summary']);lh($code===404,'other project member cannot read owner dataset');
 [$code]=lhRequest($base,$owner,'GET',['project_id'=>$f->projects[1],'id'=>$id,'action'=>'summary']);lh($code===404,'other project cannot read dataset');
 foreach(['en','ru','uk','ua'] as $language){[$code,$body]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'rows','after'=>-1,'lang'=>$language]);$expected=AIVisiory\ServiceWorkbench\LargeDatasetText::locale($language);lh($code===422&&$body['language']===$expected&&$body['message']===AIVisiory\ServiceWorkbench\LargeDatasetText::message($body['error'],$expected),'localized cursor error '.$language);[$code,$body]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'summary','lang'=>$language,'unknown'=>'PRIVATE_SENTINEL']);lh($code===422&&!str_contains($body['message'],'PRIVATE_SENTINEL')&&$body['message']!==$body['error'],'localized unknown field '.$language);}
 [$code]=lhRequest($base,$owner,'POST',$common+['action'=>'erase']);lh($code===422,'explicit deletion confirmation required');
 [$code]=lhRequest($base,$owner,'POST',$common+['action'=>'erase','confirmation'=>'DELETE LARGE DATASET']);lh($code===200,'confirmed HTTP erase');
 [$code]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$id,'action'=>'summary']);lh($code===404,'deleted data not readable');
 $nativeCases=json_decode(file_get_contents(__DIR__.'/../fixtures/p1_input_modes_20261106/extra.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
 foreach(['gsc','ga4'] as $service){
  $header=$nativeCases[$service.'/native_envelope']['input'];$nativeRows=$header['response']['rows'];$header['response']['rows']=[];$header['response']['rowCount']=count($nativeRows);$meta=$header['period']+['native'=>['header'=>$header,'rows'=>count($nativeRows)]];if($service==='ga4')$meta['currency']='KWD';
  [$code,$s]=lhRequest($base,$owner,'POST',array_replace($create,['service'=>$service,'metadata'=>$meta,'request_key'=>bin2hex(random_bytes(16))]));lh($code===200,'native HTTP create '.$service);$nativeId=$s['id'];$nc=['project_id'=>$p,'csrf'=>$csrf,'id'=>$nativeId];$append=$nc+['action'=>'append','sequence'=>0,'native'=>['header'=>$header,'rows'=>$nativeRows,'file_rows'=>count($nativeRows)]];
  foreach(['rows'=>[],'csv'=>'','json_rows'=>'[]'] as $field=>$value){[$code]=lhRequest($base,$owner,'POST',$append+[$field=>$value]);lh($code===422,'native mixed transport rejected '.$field);}
  [$code]=lhRequest($base,$owner,'POST',array_replace($append,['csrf'=>str_repeat('0',64)]));lh($code===403,'native CSRF denied');
  [$code]=lhRequest($base,$other,'POST',array_replace($append,['csrf'=>$otherCsrf]));lh($code===404,'native foreign owner denied');
  $raw=json_encode($append['native'],JSON_THROW_ON_ERROR);$rawAppend=$append;unset($rawAppend['native']);$rawAppend['native_json']=$raw;
  foreach(['native'=>$append['native'],'rows'=>[],'csv'=>'','json_rows'=>'[]'] as $field=>$value){[$code]=lhRequest($base,$owner,'POST',$rawAppend+[$field=>$value]);lh($code===422,'native raw mixed transport '.$field);}
  [$code]=lhRequest($base,$owner,'POST',array_replace($rawAppend,['project_id'=>$f->projects[1],'native_json'=>'{broken']));lh($code===404,'native raw foreign project denied before parse');
  [$code]=lhRequest($base,$owner,'POST',array_replace($rawAppend,['native_json'=>'{broken']));lh($code===422,'native raw malformed denied');
  if($service==='gsc'){[$code,$body]=lhRequest($base,$owner,'POST',array_replace($rawAppend,['native_json'=>str_replace('"rowCount":2','"rowCount":2e0',$raw)]));lh($code===422&&$body['error']==='INVALID_INTEGER','native raw manifest integer exponent not silently coerced');}
  [$code,$s]=lhRequest($base,$owner,'POST',$rawAppend);lh($code===200&&$s['rows']===count($nativeRows),'native raw HTTP append '.$service);

  [$code,$s]=lhRequest($base,$owner,'POST',$append);lh($code===200&&$s['replayed'],'native HTTP replay');
  [$code]=lhRequest($base,$owner,'POST',$nc+['action'=>'finish','rows'=>count($nativeRows),'chunks'=>1,'source_sha256'=>str_repeat('a',64)]);lh($code===200,'native HTTP finish');
  [$code,$s]=lhRequest($base,$owner,'GET',['project_id'=>$p,'id'=>$nativeId,'action'=>'summary']);lh($code===200&&!$s['independently_verified']&&($service==='gsc'?$s['metrics']['clicks']===5:$s['metrics']['revenue_cents']===1234),'native HTTP independent oracle');
  [$code]=lhRequest($base,$owner,'POST',$nc+['action'=>'erase','confirmation'=>'DELETE LARGE DATASET']);lh($code===200,'native fixture erased');
 }
 [$code]=lhRequest($base,$owner,'POST','{broken');lh($code===422,'malformed JSON');
 [$code]=lhRequest($base,$owner,'POST',str_repeat('x',600001));lh($code===413,'bounded HTTP body');
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Real local PHP HTTP, persisted sessions, CSRF, project/owner access, retained rows/groups/factors and confirmed erase; no external calls.'])."\n";
}finally{
 if(is_resource($process)){proc_terminate($process);proc_close($process);}$f->cleanup();foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);
}
