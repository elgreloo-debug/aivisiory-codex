<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
use AIVisiory\Security\Security;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$dir=sys_get_temp_dir().'/batch-limits-'.bin2hex(random_bytes(8));mkdir($dir,0700);$process=null;$n=0;$old=getenv('AIVISIORY_PILOT_LIMITS');
function blCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function blGet(string $url,string $cookie):array{
 $raw=file_get_contents($url,false,stream_context_create(['http'=>['ignore_errors'=>true,'timeout'=>10,'header'=>'Cookie: PHPSESSID='.$cookie."\r\nConnection: close"]]));$code=0;foreach($http_response_header??[] as $line)if(preg_match('~^HTTP/\S+ (\d+)~',$line,$m))$code=(int)$m[1];return [$code,$raw?:''];
}
try{
 ini_set('session.save_path',$dir);session_id('');session_start(Security::sessionOptions(false));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];$cookie=session_id();session_write_close();
 foreach(['NO','YES','broken'] as $flag){
  putenv('AIVISIORY_PILOT_LIMITS='.$flag);$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$socket)throw new RuntimeException('HTTP_TEST_PORT');$address=stream_socket_get_name($socket,false);fclose($socket);
  $process=proc_open(['php','-d','session.save_path='.$dir,'-d','zend.exception_ignore_args=1','-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$dir.'/server.log','w'],2=>['file',$dir.'/server.log','a']],$pipes,dirname(__DIR__,2));if(!is_resource($process))throw new RuntimeException('HTTP_TEST_SERVER');
  for($i=0;$i<50;$i++){if($probe=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1)){fclose($probe);break;}usleep(100000);}
  $base='http://'.$address.'/aivisiory/batch-imports';[$code]=blGet($base.'?project_id='.$f->projects[0],'');blCheck($code===401,'authentication preserved '.$flag);
  foreach(['en','ru','uk','ua'] as $lang){
   [$code,$html]=blGet($base.'?'.http_build_query(['project_id'=>$f->projects[0],'lang'=>$lang]),$cookie);
   if($flag==='broken'){blCheck($code===503&&!str_contains($html,'PILOT_LIMITS_CONFIGURATION'),'invalid configuration fails closed '.$lang);continue;}
   blCheck($code===200,'page available '.$lang.' '.$flag);$dom=new DOMDocument();@$dom->loadHTML($html);$x=new DOMXPath($dom);$hint=$x->query('//*[@id="import-limits"]');$text=$hint->item(0)?->textContent??'';
   $expected=$flag==='YES'?($lang==='en'?'10,000':'10 000'):($lang==='en'?'50,000':'50 000');$wrong=$flag==='YES'?($lang==='en'?'50,000':'50 000'):($lang==='en'?'10,000':'10 000');
   blCheck($hint->length===1&&str_contains($text,$expected)&&!str_contains($text,$wrong),'actual server row ceiling '.$lang.' '.$flag);
   blCheck(str_contains($text,'32 MiB')&&($flag==='YES'?(str_contains($text,'16 MiB')&&!str_contains($text,'64 MiB')&&!str_contains($text,'256 MiB')):(str_contains($text,'64 MiB')&&str_contains($text,'16 MiB'))),'byte limits remain distinct '.$lang.' '.$flag);
   blCheck($x->query('//input[@id="import-file" and @aria-describedby="import-limits"]')->length===1,'file field description '.$lang.' '.$flag);
   blCheck($x->query('//label/input[@id="import-file"]')->length===1,'file retains label '.$lang.' '.$flag);
   blCheck($dom->documentElement->getAttribute('lang')===($lang==='ua'?'uk':$lang),'document language '.$lang.' '.$flag);
  }
  proc_terminate($process);proc_close($process);$process=null;
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Real local authenticated SSR: active/off limits EN/RU/UA, file descriptions, invalid config 503; no imports/provider calls']).PHP_EOL;
}finally{
 if(is_resource($process)){proc_terminate($process);proc_close($process);}$f->cleanup();foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);putenv($old===false?'AIVISIORY_PILOT_LIMITS':'AIVISIORY_PILOT_LIMITS='.$old);
}
