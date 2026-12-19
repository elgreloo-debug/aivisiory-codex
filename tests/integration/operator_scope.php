<?php
declare(strict_types=1);
use AIVisiory\Platform\{OperationsReadModel as Ops,OperatorProjects as Access};
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('AIVISIORY_ENV')!=='test'
 ||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
 ||getenv('AIVISIORY_DSN')!=='mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Platform/OperatorProjects.php';
require_once __DIR__.'/../../src/Platform/OperationsReadModel.php';
function verifyScope(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);}
function deniedScope(callable $call,string $reason):void{
 try{$call();}catch(Throwable $e){if($e->getMessage()===$reason)return;throw $e;}
 throw new LogicException('Unexpected permission');
}
$a=new LargeDatasetFixture();$b=new LargeDatasetFixture();$db=$a->db;
$seed=bin2hex(random_bytes(6));
foreach(['owner','operator','auditor'] as $role){
 $emails[$role]="$role-$seed@example.invalid";
 $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused',?)")
  ->execute([$emails[$role],$role]);
 $ids[$role]=(int)$db->lastInsertId();
}
$owner=$ids['owner'];$operator=$ids['operator'];$email=$emails['operator'];
$project=$a->projects[0];
$read=fn($view,$input=[])=>Ops::load($db,$view,$input,$operator);
$empty=function()use($read){
 foreach(['projects','reports','services','jobs'] as $view)
  foreach($read($view) as $section)verifyScope($section['rows']===[],"unexpected $view");
};
$empty();
deniedScope(fn()=>Access::change($db,$operator,$project,$email,'GRANT','0'),'FORBIDDEN');
deniedScope(fn()=>Access::change($db,$owner,$project,$emails['auditor'],'GRANT','0'),'INVALID_OPERATOR');
deniedScope(fn()=>$read('billing'),'FORBIDDEN');
Access::change($db,$owner,$project,$email,'GRANT','0');
$revision=Access::version($db,$operator);
deniedScope(fn()=>Access::change($db,$owner,$project,$email,'REVOKE','0'),'STALE_ASSIGNMENT');
verifyScope(count($read('projects')[0]['rows'])===1,'same hostname in different tenants');
$db->beginTransaction();
try{
 foreach([[$a,$project],[$a,$a->projects[1]],[$b,$b->projects[0]]] as [$f,$pid]){
  $url="https://large.example/$pid";
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$pid,$url,hash('sha256',$url,true)]);
  $keys=[$f->tenant,$pid,(int)$db->lastInsertId(),$f->user];
  $db->prepare("INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json) VALUES(?,?,?,?,200,2,3,'{}')")->execute($keys);
  $db->prepare('INSERT INTO seo_jobs(tenant_id,project_id,url_id,user_id) VALUES(?,?,?,?)')->execute($keys);
  $db->prepare("INSERT INTO offline_analysis_jobs(user_id,project_id,job_id,service_id,status,revision,snapshot_json) VALUES(?,?,?,'backlinks','queued',1,'{}')")->execute([$f->user,$pid,"scope-$pid"]);
  $db->prepare("INSERT INTO service_runs(tenant_id,project_id,user_id,service_id,request_key,input_sha256,analyzer_version,source,state,issues,report_json) VALUES(?,?,?,'backlinks',?,?,'v1','USER_IMPORTED','PARTIAL',1,'{}')")
   ->execute([$f->tenant,$pid,$f->user,bin2hex(random_bytes(16)),random_bytes(32)]);
 }
 foreach(['services'=>'run_count','reports'=>'report_count','jobs'=>'job_count'] as $view=>$key){
  foreach($read($view) as $section)verifyScope(count($section['rows'])===1&&(int)$section['rows'][0][$key]===1,$key);
  foreach(Ops::load($db,$view) as $section)verifyScope((int)$section['rows'][0][$key]===3,'global '.$key);
 }
 $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$project]);$empty();
 $db->prepare('UPDATE projects SET archived_at=NULL WHERE id=?')->execute([$project]);
 $db->prepare('UPDATE platform_administrators SET enabled=0 WHERE id=?')->execute([$operator]);$empty();
 $db->prepare('UPDATE platform_administrators SET enabled=1 WHERE id=?')->execute([$operator]);
 for($n=0;$n<101;$n++){
  $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$b->tenant,"hidden-$n.example"]);
 }
 verifyScope(count($read('projects',['order'=>'desc'])[0]['rows'])===1,'scope before pagination');
 verifyScope(!$read('projects',['q'=>'hidden-'])[0]['rows']&&!$read('projects',['page'=>2])[0]['rows'],'no search or page leak');
}finally{$db->rollBack();}
Access::change($db,$owner,$project,$email,'REVOKE',$revision);
$empty();
$q=$db->prepare('SELECT action FROM operator_project_events WHERE actor_id=? AND operator_id=? AND project_id=? AND tenant_id=? ORDER BY id');
$q->execute([$owner,$operator,$project,$a->tenant]);
verifyScope($q->fetchAll(PDO::FETCH_COLUMN)===['GRANT','REVOKE'],'journal');
$a->cleanup();$b->cleanup();
echo "PASS two tenants, same hostname, 101 hidden projects, aggregate scope, archive, disable, stale request and audit\n";
