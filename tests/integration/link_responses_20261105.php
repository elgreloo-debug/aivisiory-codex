<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
use AIVisiory\ServiceWorkbench\{Store,Executor,LinkResponses,JobBridge};
use AIVisiory\Services\{OfflineJobQueue as Queue,OfflineJobLifecycle as Lifecycle};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$out=getenv('AIVISIORY_LINK_RESPONSES_OUT')?:'';if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_-]+$~D',$out)||is_file(__DIR__.'/../../'.$out.'/receipt.json')))throw new RuntimeException('INVALID_OR_SEALED_OUTPUT');
$db=AIVisiory\Infrastructure\Db::connect();$t=$u=$other=$p=null;$count=0;$tag=bin2hex(random_bytes(8));
function li(bool $ok,string $name):void{global $count;if(!$ok)throw new RuntimeException($name);$count++;}
function linkDenied(callable $f,string $message):void{try{$f();throw new LogicException('denial expected');}catch(RuntimeException|DomainException $e){li($e->getMessage()===$message,'deny '.$message);}}
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Link acceptance '.$tag]);$t=(int)$db->lastInsertId();
 foreach(['owner','member'] as $role){$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$tag.'-'.$role.'@example.invalid']);$id=(int)$db->lastInsertId();if($role==='owner')$u=$id;else $other=$id;$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$t,$id,$role]);}
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();foreach([$u,$other] as $id)$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$id]);
 $page='https://example.org/start/';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$page,hash('sha256',$page,true)]);$urlId=(int)$db->lastInsertId();
 foreach([404,410,429,503,200] as $status){$data=['html'=>'<a href="/target">Target</a>','link_responses'=>[['url'=>'https://example.org/target','status'=>$status,'observed_at'=>'2026-11-01T12:00:00Z']]];$key=bin2hex(random_bytes(16));$saved=Store::save($db,$t,$u,$p,'broken_links',$data,$key,'ru',$urlId);$id=$saved['report_id'];$row=Store::get($db,$t,$u,$p,$id);
  li($row['result']['version']===LinkResponses::VERSION,'saved method');li(strlen($row['result']['metric_provenance']['broken_observations']['sample_scope']['http_observed_targets_sha256'])===64,'saved target scope');li($row['result']['metrics']['broken_observations']===(in_array($status,[404,410],true)?1:($status===200?0:null)),'saved meaning '.$status);
  li(Store::save($db,$t,$u,$p,'broken_links',$data,$key,'ru',$urlId)['replayed'],'idempotent current method');
  $q=$db->prepare('SELECT analyzer_version FROM service_runs WHERE id=?');$q->execute([$id]);li($q->fetchColumn()===LinkResponses::VERSION,'DB analyzer method');
  $job=JobBridge::prepare($db,$t,$u,$p,$id,$data,'ru');li($job['status']==='VALIDATED'&&!$job['billable'],'prepared without billing');$frozen=Queue::readInput($db,$u,$p,'report-'.$id);li($frozen['workbench_version']===LinkResponses::VERSION,'frozen method');$computed=JobBridge::execute(Lifecycle::advance($job,'RUNNING'),$frozen,$p);$actual=$computed['metrics'];$expected=$row['result']['metrics'];ksort($actual);ksort($expected);li($actual===$expected,'trusted worker same metrics');
  linkDenied(fn()=>Store::get($db,$t,$other,$p,$id),'LOCAL_REPORT_NOT_FOUND');linkDenied(fn()=>JobBridge::prepare($db,$t,$other,$p,$id,$data,'ru'),'LOCAL_REPORT_NOT_FOUND');
  $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);linkDenied(fn()=>Store::get($db,$t,$u,$p,$id),'FORBIDDEN');$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  $db->prepare('UPDATE service_runs SET analyzer_version=? WHERE id=?')->execute([Executor::VERSION,$id]);linkDenied(fn()=>JobBridge::prepare($db,$t,$u,$p,$id,$data,'ru'),'REPORT_METHOD_CHANGED');$db->prepare('UPDATE service_runs SET analyzer_version=? WHERE id=?')->execute([LinkResponses::VERSION,$id]);
 }
 // The version update is restricted to broken_links; another existing service keeps its digest/job format.
 $data=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true)['inputs']['gsc'];$saved=Store::save($db,$t,$u,$p,'gsc',$data,bin2hex(random_bytes(16)));$id=$saved['report_id'];li(Store::get($db,$t,$u,$p,$id)['result']['version']===Executor::VERSION,'GSC method retained');$job=JobBridge::prepare($db,$t,$u,$p,$id,$data);li(Queue::readInput($db,$u,$p,'report-'.$id)['workbench_version']===Executor::VERSION,'GSC frozen method retained');
 $bad=['html'=>'<a href="/target">Target</a>','link_responses'=>null];$before=(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();try{Store::save($db,$t,$u,$p,'broken_links',$bad,bin2hex(random_bytes(16)),'en',$urlId);throw new LogicException('invalid capture saved');}catch(InvalidArgumentException $e){li($e->getMessage()==='INVALID_ROWS','invalid capture rejected');}li((int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn()===$before,'no partial write');
 if($out!=='')file_put_contents(__DIR__.'/../../'.$out.'/persistence.json',json_encode(['status'=>'PASS','assertions'=>$count,'scope'=>'Own disposable MySQL fixtures; current/legacy method, storage/replay, worker freeze/execute, ACL/revocation, rollback; no paid/provider dispatch'],JSON_PRETTY_PRINT));echo "PASS $count link storage/job assertions\n";
}finally{
 if($p!==null){foreach(['offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$p]);}
 if($t!==null)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$t]);foreach([$u,$other] as $id)if($id!==null)$db->prepare('DELETE FROM users WHERE id=?')->execute([$id]);if($t!==null)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);
}
