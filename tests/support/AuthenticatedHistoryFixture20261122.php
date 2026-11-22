<?php
declare(strict_types=1);
// CLI-owned disposable fixture. Session credentials travel only over the private parent pipe.
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
ini_set('session.use_cookies','0');session_cache_limiter('');
$f=new LargeDatasetFixture();$db=$f->db;$server=null;$sid=null;$log=tempnam(sys_get_temp_dir(),'history-http-');
try{
 $input=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];$ids=[];
 for($i=0;$i<21;$i++)$ids[]=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),'en')['report_id'];
 $foreign=Store::save($db,$f->tenant,$f->other,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),'en')['report_id'];
 $snapshot=static function()use($db,$f):array{$q=$db->prepare('SELECT id,report_json FROM service_runs WHERE tenant_id=? ORDER BY id');$q->execute([$f->tenant]);return $q->fetchAll(PDO::FETCH_KEY_PAIR);};$before=$snapshot();
 session_start(\AIVisiory\Security\Security::sessionOptions(false));$sid=session_id();$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];session_write_close();
 $bind=getenv('AIVISIORY_BROWSER_BIND')==='0.0.0.0'?'0.0.0.0':'127.0.0.1';$socket=stream_socket_server('tcp://'.$bind.':0');if(!$socket)throw new RuntimeException('PORT_FAILED');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','tests/support/AuthenticatedHistoryRouter20261122.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_FAILED');
 $port=(int)substr($address,strrpos($address,':')+1);$ready=false;for($i=0;$i<60;$i++){$s=@stream_socket_client('tcp://127.0.0.1:'.$port,$errno,$error,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 echo json_encode(['port'=>$port,'sid'=>$sid,'project'=>$f->projects[0],'ids'=>$ids,'foreign'=>$foreign],JSON_THROW_ON_ERROR)."\n";flush();
 while(($line=fgets(STDIN))!==false){$command=trim($line);if($command==='revoke'){$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND user_id=? AND project_id=?')->execute([$f->tenant,$f->user,$f->projects[0]]);echo "REVOKED\n";flush();}elseif($command==='finish')break;else throw new RuntimeException('UNKNOWN_COMMAND');}
 if($snapshot()!==$before)throw new RuntimeException('READONLY_HISTORY_CHANGED');
 echo "CLEAN_READONLY\n";flush();
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 if($sid!==null){session_start();$_SESSION=[];session_destroy();}
 $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();if(is_file($log))unlink($log);
}
