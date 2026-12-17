<?php
declare(strict_types=1);
// CLI-owned disposable fixture. Session credentials travel only over the private parent pipe.
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
ini_set('session.use_cookies','0');session_cache_limiter('');
$capMode=($argv[1]??'')==='--workbench-cap';$aborted=false;$saveMode=($argv[1]??'')==='--workbench-save';$methodMode=($argv[1]??'')==='--method-preparation';$profiles=[];
$f=new LargeDatasetFixture();$db=$f->db;$server=null;$sid=null;$log=tempnam(sys_get_temp_dir(),'history-http-');
try{
 $input=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];$ids=[];
 if($methodMode){
  foreach(['en','ru','uk','ua'] as $lang){$profile=[];
   foreach(['legacy','current','replacement'] as $kind){$id=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),$lang)['report_id'];$ids[]=$id;$profile[$kind]=$id;
    if($kind==='legacy'){$record=Store::get($db,$f->tenant,$f->user,$f->projects[0],$id)['result'];$method='decline-strict-input-20261113';$record['version']=$method;foreach($record['recommendations'] as &$rec)$rec['analysis_version']=$method;unset($rec);
     $hash=hash('sha256',json_encode(['decline_detection',null,null,$input,\AIVisiory\LocalAnalysis\WorkspaceText::locale($lang),$method],JSON_THROW_ON_ERROR),true);
     $db->prepare('UPDATE service_runs SET analyzer_version=?,input_sha256=?,report_json=? WHERE id=? AND tenant_id=? AND user_id=?')->execute([$method,$hash,json_encode($record,JSON_THROW_ON_ERROR),$id,$f->tenant,$f->user]);
    }
   }$profiles[$lang]=$profile;
  }
 }else for($i=0;$i<21;$i++)$ids[]=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),'en')['report_id'];
 $foreign=Store::save($db,$f->tenant,$f->other,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),'en')['report_id'];
 $snapshot=static function()use($db,$f):array{$q=$db->prepare('SELECT id,report_json FROM service_runs WHERE tenant_id=? ORDER BY id');$q->execute([$f->tenant]);return $q->fetchAll(PDO::FETCH_KEY_PAIR);};$before=$snapshot();
 session_start(\AIVisiory\Security\Security::sessionOptions(false));$sid=session_id();$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];session_write_close();
 $bind=getenv('AIVISIORY_BROWSER_BIND')==='0.0.0.0'?'0.0.0.0':'127.0.0.1';$socket=stream_socket_server('tcp://'.$bind.':0');if(!$socket)throw new RuntimeException('PORT_FAILED');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','tests/support/AuthenticatedHistoryRouter20261122.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_FAILED');
 $port=(int)substr($address,strrpos($address,':')+1);$ready=false;for($i=0;$i<60;$i++){$s=@stream_socket_client('tcp://127.0.0.1:'.$port,$errno,$error,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 $clearJobs=static function()use($db,$f,$profiles):int{
  $q=$db->prepare('SELECT job_id,status FROM offline_analysis_jobs WHERE user_id=? AND project_id=?');$q->execute([$f->user,$f->projects[0]]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$allowed=[];foreach($profiles as $profile)foreach(['current','replacement'] as $kind)$allowed[]='report-'.$profile[$kind];
  foreach($rows as $row)if($row['status']!=='VALIDATED'||!in_array($row['job_id'],$allowed,true))throw new RuntimeException('UNEXPECTED_JOB_OR_EXECUTION');
  $q=$db->prepare('SELECT COUNT(*) FROM offline_job_billing_links WHERE user_id=? AND project_id=?');$q->execute([$f->user,$f->projects[0]]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('UNEXPECTED_BILLING_LINK');
  $q=$db->prepare('SELECT COUNT(*) FROM wallet_accounts WHERE user_id=?');$q->execute([$f->user]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('UNEXPECTED_WALLET');
  foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=?')->execute([$f->user,$f->projects[0]]);
  return count($rows);
 };
 echo json_encode(['port'=>$port,'sid'=>$sid,'project'=>$f->projects[0],'ids'=>$ids,'foreign'=>$foreign,'profiles'=>$profiles,'input'=>$input],JSON_THROW_ON_ERROR)."\n";flush();
 while(($line=fgets(STDIN))!==false){$command=trim($line);if($command==='rotate-csrf'&&$saveMode){
   if(!session_start()||session_id()!==$sid)throw new RuntimeException("SESSION_REOPEN_FAILED");
   $_SESSION['csrf']=bin2hex(random_bytes(32));session_write_close();
   echo "ROTATED\n";flush();
  }elseif($command==='revoke'){$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND user_id=? AND project_id=?')->execute([$f->tenant,$f->user,$f->projects[0]]);echo "REVOKED\n";flush();}elseif($command==='clear-method-jobs'&&$methodMode){echo 'CLEAN_JOBS '.$clearJobs()."\n";flush();}elseif($command==='abort'&&($saveMode||$capMode)){$aborted=true;break;}elseif($command==='finish')break;else throw new RuntimeException('UNKNOWN_COMMAND');}
 $after=$snapshot();foreach($before as $id=>$json)if(($after[$id]??null)!==$json)throw new RuntimeException('READONLY_HISTORY_CHANGED');
 if(!$saveMode&&!$capMode&&$after!==$before)throw new RuntimeException('READONLY_HISTORY_CHANGED');
 if($saveMode||$capMode){
  $expected=$capMode?16:18;$new=array_diff_key($after,$before);if(!$aborted&&count($new)!==$expected)throw new RuntimeException('UNEXPECTED_EXPLICIT_SAVE_COUNT');
  foreach(array_keys($new) as $id){$q=$db->prepare('SELECT user_id,project_id,service_id FROM service_runs WHERE id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);if((int)$row['user_id']!==$f->user||(int)$row['project_id']!==$f->projects[0]||$row['service_id']!=='decline_detection')throw new RuntimeException('UNEXPECTED_SAVED_SCOPE');}
  foreach(['offline_analysis_jobs','wallet_accounts'] as $table){$q=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE user_id=?');$q->execute([$f->user]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('UNEXPECTED_EXECUTION_OR_WALLET');}
 }
 if($methodMode)$clearJobs();
 echo (($saveMode||$capMode)?($aborted?"CLEAN_ABORTED":($capMode?"CLEAN_CAP_SAVES":"CLEAN_EXPLICIT_SAVES")):"CLEAN_READONLY")."\n";flush();
}finally{
 if(is_resource($server)){proc_terminate($server);proc_close($server);}
 if($sid!==null){session_start();$_SESSION=[];session_destroy();}
 if($methodMode)foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=?')->execute([$f->user,$f->projects[0]]);
 $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();if(is_file($log))unlink($log);
}
