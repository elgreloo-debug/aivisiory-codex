<?php
declare(strict_types=1);
// Standalone CLI regression. Expired sessions must be rejected before a DB connection.
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Security.php';
use AIVisiory\Security\Security;
$dir=sys_get_temp_dir().'/expiry-'.bin2hex(random_bytes(12));
if(!mkdir($dir,0700))throw new RuntimeException('Temporary directory unavailable');
$server=null;
try{
    session_save_path($dir);
    $socket=stream_socket_server('tcp://127.0.0.1:0');
    $host=stream_socket_get_name($socket,false);
    fclose($socket);
    $server=proc_open([PHP_BINARY,'-d',"session.save_path=$dir",'-d','display_errors=0','-S',$host,'-t',__DIR__.'/../public'],
        [['file','/dev/null','r'],['file','/dev/null','a'],['file','/dev/null','a']],$pipes,null,
        ['LD_LIBRARY_PATH'=>(string)getenv('LD_LIBRARY_PATH'),'AIVISIORY_ENV'=>'test','AIVISIORY_DSN'=>'disabled:invalid']);
    if(!is_resource($server))throw new RuntimeException('Cannot start test server');
    for($i=0;$i<100;$i++){
        if(!proc_get_status($server)['running'])throw new RuntimeException('Test server stopped');
        $ready=@stream_socket_client("tcp://$host",$errno,$error,0.1);
        if($ready){fclose($ready);break;}
        usleep(20000);
    }
    if(!$ready)throw new RuntimeException('Loopback unavailable');
    $checks=0;
    foreach(['idle'=>[1900,1801],'absolute'=>[28801,10]] as $case=>[$age,$idle]){
        foreach(['page','page_set','service'] as $kind){
            session_id('');
            session_start(Security::sessionOptions(false));
            $csrf=bin2hex(random_bytes(32));
            $_SESSION=['tenant_id'=>1,'user_id'=>1,'authenticated_at'=>time()-$age,
                'last_seen_at'=>time()-$idle,'credentials_version'=>1,'csrf'=>$csrf];
            $cookie=session_name().'='.session_id();
            session_write_close();
            $payload=json_encode(['project_id'=>1,'report_kind'=>$kind,'csrf'=>$csrf,'request_key'=>bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR);
            $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nCookie: $cookie",
                'content'=>$payload,'follow_location'=>0,'ignore_errors'=>true,'timeout'=>3]]);
            $raw=file_get_contents("http://$host/api/local_reports.php",false,$ctx);
            if(!preg_match('~^HTTP/\S+ 401\b~',$http_response_header[0]??'')||
                json_decode($raw,true,16,JSON_THROW_ON_ERROR)!==['error'=>'UNAUTHENTICATED'])
                throw new RuntimeException("Wrong response for $case $kind");
            $checks++;
        }
    }
    echo "PASS $checks loopback POSTs, idle and absolute expiry, three report kinds, HTTP 401 before DB\n";
}finally{
    if(is_resource($server)){proc_terminate($server);proc_close($server);}
    foreach(glob($dir.'/sess_*') as $file)unlink($file);
    rmdir($dir);
}
