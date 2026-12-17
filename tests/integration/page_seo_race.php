<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\{PageReportPipeline,PageCheckHistory};
$dsn=(string)getenv('AIVISIORY_DSN');
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||
 !preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn))exit(77);
$db=Db::connect();$tag=bin2hex(random_bytes(8));$tenant=$project=$user=$urlId=0;$rows=[];
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
$html='<html><head><title>Test</title></head><body><h1>Test</h1></body></html>';
if(($argv[1]??'')==='child'){
 [$tenant,$user,$project,$urlId,$url,$key]=json_decode(fgets(STDIN),true,16,JSON_THROW_ON_ERROR);
 echo "READY\n";fflush(STDOUT);
 if(trim((string)fgets(STDIN))!=='GO')exit(1);
 echo json_encode(Store::save($db,$tenant,$user,$project,'page_seo',compact('url','html'),$key,'en',$urlId),JSON_THROW_ON_ERROR);
 exit;
}
$children=[];
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO factor persistence '.$tag]);$tenant=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['demo-factor-'.$tag.'@example.invalid']);$user=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenant,$user]);
 $host='demo-'.$tag.'.example.invalid';$url='https://'.$host.'/a';
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,$host]);$project=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$user]);
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
 $key=bin2hex(random_bytes(16));
 $write=static fn($input)=>Store::save($db,$tenant,$user,$project,'page_seo',$input,$key,'en',$urlId);
 $count=static fn()=>(int)$db->query("SELECT COUNT(*) FROM service_runs WHERE project_id=".$project)->fetchColumn();
 foreach(['/b','/a?other=1'] as $path){
  try{$write(['url'=>'https://'.$host.$path,'html'=>$html]);throw new LogicException('WRONG_URL_ACCEPTED');}
  catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_HTML_INPUT')throw $e;}
  if($db->inTransaction()||$count()!==0)throw new LogicException('FAILED_ROLLBACK');
 }
 for($i=0;$i<2;$i++){
  $proc=proc_open([getenv('PHP_BIN')?:PHP_BINARY,__FILE__,'child'],[['pipe','r'],['pipe','w'],STDERR],$pipes);
  if(!is_resource($proc))throw new RuntimeException('CHILD_START');
  $children[$i]=[$proc,$pipes];
  fwrite($pipes[0],json_encode([$tenant,$user,$project,$urlId,$url,$key])."\n");
  stream_set_timeout($pipes[1],30);
  if(trim((string)fgets($pipes[1]))!=='READY')throw new RuntimeException('CHILD_NOT_READY');
 }
 foreach($children as [$proc,$pipes])fwrite($pipes[0],"GO\n");
 $results=[];
 foreach($children as [$proc,$pipes]){
  $results[]=json_decode(stream_get_contents($pipes[1]),true,16,JSON_THROW_ON_ERROR);
  if(proc_close($proc)!==0)throw new RuntimeException('CHILD_FAILED');
 }
 if($count()!==1||$results[0]['report_id']!==$results[1]['report_id']||$results[0]['replayed']===$results[1]['replayed'])throw new LogicException('DUPLICATE');
 try{$write(['url'=>$url,'html'=>$html.' ']);throw new LogicException('CHANGED_REPLAY');}
 catch(DomainException $e){if($e->getMessage()!=='IDEMPOTENCY_CONFLICT')throw $e;}
 if(!$write(compact('url','html'))['replayed']||$count()!==1)throw new LogicException('RETRY');
 $db->prepare('UPDATE project_memberships SET revoked_at=NOW() WHERE project_id=?')->execute([$project]);
 try{$write(compact('url','html'));throw new LogicException('REVOKED_REPLAY');}
 catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 echo "PASS URL binding, rollback, concurrent writes, conflict, retry and revoked replay\n";
}finally{
 foreach($children as [$proc,$pipes])if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
 if($project){
  $db->prepare('DELETE FROM seo_jobs WHERE project_id=?')->execute([$project]);
  $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM seo_page_checks WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_memberships WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
