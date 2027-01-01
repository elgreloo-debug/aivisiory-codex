<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/RawSourceImport.php';
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImportText.php';
use AIVisiory\Security\Security;
use AIVisiory\ServiceWorkbench\{RawSourceImport as R,PilotLimits as P,BatchImportText as T};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$n=0;
function checkRaw(bool $condition,string $name):void{global $n;if(!$condition)throw new RuntimeException($name);$n++;}
function checkAccessHeading(DOMXPath $xp,string $lang,string $code):bool {
 // The cabinet can wrap its heading in a card. Require one visible, localized main heading.
 $path='/html[@lang="'.$lang.'"]/body/main//h1';
 $nodes=$xp->query($path);
 return $nodes->length===1 && trim($nodes->item(0)->textContent)===T::message($code,$lang)
    && !$xp->evaluate('boolean(ancestor-or-self::*[@hidden or @inert or @aria-hidden="true" or self::template])',$nodes->item(0));
}
foreach(range(0,R::MAX_STAGED_SOURCES-1) as $active){
 $needed=R::MIN_FREE_BYTES+($active+1)*P::MAX_SOURCE_FILE_BYTES;
 checkRaw(!R::hasStagingCapacity($needed-1,$active),'reserve rejects one byte below '.$active);
 checkRaw(R::hasStagingCapacity($needed,$active),'reserve exact boundary '.$active);
}
checkRaw(!R::hasStagingCapacity(PHP_INT_MAX,8),'ninth staged source denied');
checkRaw(!R::hasStagingCapacity(INF,0)&&!R::hasStagingCapacity(-1,0)&&!R::hasStagingCapacity(0,-1),'invalid capacity measurements');
$f=new LargeDatasetFixture();$foreign=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$server=null;$sid=null;
$tmp=sys_get_temp_dir().'/raw-import-http-'.bin2hex(random_bytes(12));
mkdir($tmp,0700);$log=$tmp.'/server.log';$stage=$tmp.'/aivisiory-source-imports';mkdir($stage,0700);putenv('AIVISIORY_RAW_SOURCE_DIR='.$stage);
putenv('AIVISIORY_PILOT_LIMITS=YES');putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
try{
 session_start(Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));
 $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'credentials_version'=>1,'authenticated_at'=>time(),'last_seen_at'=>time(),'csrf'=>$csrf];session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open([PHP_BINARY,'-d','post_max_size=17M','-d','display_errors=0','-d','log_errors=1','-d','sys_temp_dir='.$tmp,'-d','session.save_path='.session_save_path(),'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
 $ready=false;for($i=0;$i<60;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}checkRaw($ready,'local server ready');
 $request=static function(string $route,string $method,string $body='',bool $authenticated=true,?string $type=R::TYPE)use($address,$sid):array{
  $headers="Connection: close\r\n".($authenticated?'Cookie: PHPSESSID='.$sid."\r\n":'').($type!==null?'Content-Type: '.$type."\r\n":'');
  $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>$headers,'content'=>$body,'ignore_errors'=>true,'timeout'=>15]]);
  $raw=file_get_contents('http://'.$address.'/aivisiory/'.$route,false,$ctx);preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0]??'',$m);
  if (str_contains($raw,"<b>Warning")||str_contains($raw,"<b>Fatal error")) throw new RuntimeException($raw);return [(int)($m[1]??0),$raw,$http_response_header??[]];
 };
 $counts=static function()use($db,$f):array{$values=[];foreach(['service_import_sessions','large_datasets','service_runs'] as $table){$q=$db->prepare("SELECT COUNT(*) FROM $table WHERE tenant_id=?");$q->execute([$f->tenant]);$values[]=(int)$q->fetchColumn();}return $values;};
 $csv="date,query,url,clicks,impressions,position\n2026-10-20,probe,https://large.example/a,1,2,3\n";
 $header=['csrf'=>$csrf,'project_id'=>$p,'service'=>'gsc','metadata'=>['start'=>'2026-10-01','end'=>'2026-10-31'],'request_key'=>bin2hex(random_bytes(16)),'format'=>'csv','sha256'=>hash('sha256',$csv)];
 $body=static fn(array $h,string $file):string=>json_encode($h,JSON_THROW_ON_ERROR)."\n".$file;
 $before=$counts();
 foreach(['batch-imports','large-datasets'] as $route){
  foreach(['en','ru','ua'] as $locale){
   $lang=T::locale($locale);$query='?lang='.$locale;
   [$status,$raw,$headers]=$request('api/'.$route.$query,'POST',$body($header,$csv),false);$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
   checkRaw($status===401&&$j['error']==='UNAUTHENTICATED'&&$j['language']===$lang&&$j['message']===T::message('UNAUTHENTICATED',$lang),'anonymous localized raw import '.$route.' '.$locale);
   checkRaw(in_array('Cache-Control: no-store',$headers,true)||str_contains(implode("\n",$headers),'no-store'),'no-store on raw error');
   [$status,$raw]=$request($route.$query,'GET','',false,null);$dom=new DOMDocument();@$dom->loadHTML($raw);$xp=new DOMXPath($dom);
   checkRaw($status===401&&checkAccessHeading($xp,$lang,'UNAUTHENTICATED'),'localized accessible unauthorized page '.$route.' '.$locale);
   [$status,$raw]=$request($route.$query,'POST','',false,null);$dom=new DOMDocument();@$dom->loadHTML($raw);$xp=new DOMXPath($dom);
   checkRaw($status===405&&checkAccessHeading($xp,$lang,'METHOD_NOT_ALLOWED'),'localized accessible method rejection '.$route.' '.$locale);
  }
  foreach([
   [array_replace($header,['csrf'=>str_repeat($csrf[0]==='a'?'b':'a',64)]),403,'CSRF_INVALID'],
   [array_replace($header,['project_id'=>$foreign->projects[0]]),403,'FORBIDDEN'],
   [array_replace($header,['sha256'=>str_repeat('0',64)]),409,'LARGE_SOURCE_CHANGED']
  ] as [$h,$expected,$code]){
   [$status,$raw]=$request('api/'.$route.'?lang=ua','POST',$body($h,$csv));$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
   checkRaw($status===$expected&&$j['error']===$code&&$j['language']==='uk','rejected '.$code.' '.$route.' got '.$status.' '.$raw);
   checkRaw($counts()===$before,'no persisted state '.$code.' '.$route);
  }
  // A measured HTTP request crossing the source/header ceiling never creates state.
  $oversized=str_repeat('x',P::MAX_SOURCE_FILE_BYTES+R::HEADER_BYTES+1);
  [$status,$raw]=$request('api/'.$route.'?lang=ua','POST',$oversized);unset($oversized);$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
  checkRaw($status===413&&$j['error']==='REQUEST_TOO_LARGE'&&$j['language']==='uk'&&$j['message']===T::message('PILOT_SOURCE_FILE_LIMIT','uk'),'oversize raw HTTP rejected before parse '.$route);
  checkRaw($counts()===$before,'oversize request persists nothing');
  // Staging fails closed for nonregular entries, without opening them.
  $bad=$stage.'/source-invalid';mkdir($bad,0700);
  try{[$status,$raw]=$request('api/'.$route.'?lang=ru','POST',$body($header,$csv));$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);checkRaw($status===503&&$j['error']==='SOURCE_STORAGE_UNAVAILABLE','directory in staging rejected');}
  finally{rmdir($bad);}
  checkRaw($counts()===$before,'staging rejection persists nothing');
  if(function_exists('posix_mkfifo')){
   checkRaw(posix_mkfifo($bad,0600),'FIFO fixture');
   try{[$status,$raw]=$request('api/'.$route.'?lang=ru','POST',$body($header,$csv));$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);checkRaw($status===503&&$j['error']==='SOURCE_STORAGE_UNAVAILABLE','FIFO denied without blocking');}
   finally{unlink($bad);}
  }
  // Exact positive control: same authenticated cookie and valid input, no provider.
  [$status,$raw]=$request('api/'.$route.'?lang=ua','POST',$body($header,$csv));$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
  checkRaw($status===200&&($j['result']['state']??null)==='COMPLETED'&&($j['source_file']['sha256']??null)===$header['sha256'],'completed raw control '.$route.' got '.$status.' '.$raw);
  checkRaw(count(glob($stage.'/source-*')?:[])===0,'staged bytes removed');
  $before=$counts();
  $header['request_key']=bin2hex(random_bytes(16));
 }
 // Explicit staging mount cannot silently fall back to /tmp when unavailable.
 rename($stage,$stage.'-offline');
 try{
  [$status,$raw]=$request('api/batch-imports?lang=ru','POST',$body($header,$csv));$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
  checkRaw($status===503&&$j['error']==='SOURCE_STORAGE_UNAVAILABLE'&&!is_dir($stage),'missing configured directory fails closed');
  checkRaw($counts()===$before,'missing directory persists nothing');
 }finally{rename($stage.'-offline',$stage);}
 // Actual membership revocation with a valid cookie and CSRF token.
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
 foreach(['batch-imports','large-datasets'] as $route){
  [$status,$raw]=$request('api/'.$route.'?lang=ru','POST',$body($header,$csv));$j=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
  checkRaw($status===403&&$j['error']==='FORBIDDEN','revoked project denied '.$route);
  checkRaw($counts()===$before,'revocation persists nothing '.$route);
 }
 $result=json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Raw import HTTP, staging reservation, ACL, CSRF, revocation, EN/RU/UA errors, positive controls; actual disposable MySQL','provider_calls'=>0,'customer_charges'=>0]).PHP_EOL;
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 if($sid!==null){session_id($sid);session_start(Security::sessionOptions(false));session_destroy();}
 foreach(['service_import_sessions','service_runs'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);$f->cleanup();$foreign->cleanup();
 foreach(glob($stage.'/*')?:[] as $file)if(is_file($file)||is_link($file))unlink($file);rmdir($stage);if(is_file($log))unlink($log);rmdir($tmp);
}
echo $result;
