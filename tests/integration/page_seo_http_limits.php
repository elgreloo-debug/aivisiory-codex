<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;
$url='https://large.example/http';$key=bin2hex(random_bytes(16));
$log=tempnam(sys_get_temp_dir(),'page-http-');$server=null;$sid=null;
try{
 session_start(Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];session_write_close();
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
 $uid=(int)$db->lastInsertId();
 $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();
 foreach(['8M','64M'] as $limit){
  $socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);
  $server=proc_open([getenv('PHP_BIN')?:PHP_BINARY,'-d','memory_limit='.$limit,'-d','display_errors=0','-d','session.save_path='.session_save_path(),'-S',$address,'-t','public','scripts/dev_router.php'],[['file','/dev/null','r'],['file',$log,'a'],['file',$log,'a']],$pipes,dirname(__DIR__,2));
  for($i=0;$i<60;$i++){
   if($s=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1)){fclose($s);break;}
   usleep(50000);
  }
  $post=static function(bool $saved,string $html,bool $valid=true)use($address,$csrf,$sid,$p,$key,$url,$uid,$limit):array{
   $input=['url'=>$url,'html'=>$html];
   $payload=['project_id'=>$p,'csrf'=>$valid?$csrf:'wrong','service'=>'page_seo','lang'=>'ru'];
   if($saved)$payload+=['report_kind'=>'service','data'=>$input,'url_id'=>$uid,'request_key'=>$key];
   else $payload['input']=$input;
   // A dense array expands past 8 MiB on decode even with warm OPcache.
   // Keep the encoded request within both endpoints' normal body limits.
   if($limit==='8M')$payload['pressure']=array_fill(0,300000,0);
   $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: PHPSESSID=$sid\r\nConnection: close\r\n",
    'content'=>json_encode($payload,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>20]]);
   $raw=file_get_contents('http://'.$address.'/aivisiory/api/'.($saved?'local-reports':'local-analyze'),false,$ctx);
   preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);
   $body=json_decode($raw,true,128);
   if(!is_array($body))throw new LogicException('INVALID_JSON HTTP '.$m[1].' bytes '.strlen($raw));
   return [(int)$m[1],$body['error']??null,$body['report_id']??null];
  };
  $good='<html><head><title>Test</title></head><body><h1>Title</h1>'.str_repeat('<h2>Sample</h2>',1999).str_repeat(' ',990000).'</body></html>';
  foreach([false,true] as $saved){
   if($limit==='8M'){
    $r=$post($saved,substr($good,0,400000).'</body></html>');
    if($r!==[503,'ANALYSIS_MEMORY_LIMIT',null]||$count()!==0)throw new LogicException(json_encode($r));
    continue;
   }
   foreach([['<p>x</p>',false,403,'FORBIDDEN'],[str_repeat('<h2>x</h2>',2001),true,422,'CONTENT_LIMIT_EXCEEDED'],
     [str_repeat('<p>x</p>',26000),true,422,'HTML_COMPLEXITY_LIMIT']] as [$html,$valid,$status,$code]){
    $r=$post($saved,$html,$valid);
    if($r!==[$status,$code,null]||$count()!==0)throw new LogicException(json_encode([$saved,$code,$r]));
   }
  }
  if($limit==='64M'){
   $preview=$post(false,$good);$first=$post(true,$good);$again=$post(true,$good);
   if($preview[0]!==200||$first[0]!==201||!$first[2]||$again!==[200,null,$first[2]]||$count()!==1)throw new LogicException(json_encode([$preview,$first,$again]));
  }
  proc_terminate($server);proc_close($server);$server=null;
 }
 echo "PASS HTTP memory, CSRF, content, DOM, preview, save and replay\n";
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 if(is_file($log))unlink($log);
 if($sid&&session_save_path()!==''&&is_file($file=session_save_path().'/sess_'.$sid))unlink($file);
 foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}
