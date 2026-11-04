<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=AIVisiory\Infrastructure\Db::connect();$fixture=json_decode(file_get_contents(__DIR__.'/../fixtures/semantic_acceptance_20261103/services.json'),true,512,JSON_THROW_ON_ERROR);$fixture['cases']=array_intersect_key($fixture['cases'],array_flip(['page_seo','technical_seo','robots_sitemap','indexability','fix_verification']));
foreach($fixture['cases'] as &$case)$case['input']['crawl_evidence']=['robots'=>['status'=>200,'observed_at'=>'2026-11-01T00:00:00Z','body'=>"User-agent: *\nDisallow: /private\n"],'sitemap'=>['status'=>200,'observed_at'=>'2026-11-01T00:00:00Z','body'=>'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.org/a</loc></url></urlset>']];unset($case);
$tag=bin2hex(random_bytes(8));$tenants=[];$users=[];$projects=[];$checks=0;$ledger=[];
function persistenceAssert(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
function persistenceDenied(callable $call,string $error):void{try{$call();throw new LogicException('unexpected authorization '.$error);}catch(RuntimeException|DomainException $e){persistenceAssert($e->getMessage()===$error,'expected '.$error);}}
try{
 for($i=0;$i<2;$i++){
  $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['semantic fixture '.$tag.' '.$i]);$tenants[]=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['semantic-'.$tag.'-'.$i.'@example.invalid']);$users[]=(int)$db->lastInsertId();
  $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenants[$i],$users[$i]]);
  $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenants[$i],'example.org']);$projects[]=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenants[$i],$projects[$i],$users[$i]]);
 }
 [$t,$otherTenant]=$tenants;[$u,$otherUser]=$users;[$p,$foreignProject]=$projects;
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'member')")->execute([$t,$otherUser]);
 $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$otherUser]);
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'other.example.org']);$sameTenantProject=(int)$db->lastInsertId();$projects[]=$sameTenantProject;
 $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$sameTenantProject,$u]);
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$fixture['url'],hash('sha256',$fixture['url'],true)]);$urlId=(int)$db->lastInsertId();
 $baseline=Store::save($db,$t,$u,$p,'page_seo',['html'=>$fixture['html_baseline']],bin2hex(random_bytes(16)),'en',$urlId)['report_id'];
 foreach($fixture['cases'] as $id=>$case){
  $data=$case['input'];if(in_array($id,['reports','fix_verification'],true))$data['report_id']=$baseline;
  $key=bin2hex(random_bytes(16));$saved=Store::save($db,$t,$u,$p,$id,$data,$key,'en',$urlId);$rid=$saved['report_id'];$r=Store::get($db,$t,$u,$p,$rid);
  persistenceAssert($r['result']['service']===$id&&$r['result']['project_id']===$p,$id.' actual persistence');
  persistenceAssert(count($r['result']['detail']['crawl_factor_observations'])===($id==='indexability'?1:3),$id.' canonical factors persisted');
  foreach($r['result']['detail']['crawl_factor_observations'] as $factor)persistenceAssert(strlen($factor['evidence']['content_sha256'])===64&&$factor['certified']===false,$id.' immutable content binding and honest certification');
  $replay=Store::save($db,$t,$u,$p,$id,$data,$key,'en',$urlId);persistenceAssert($replay['report_id']===$rid&&$replay['replayed'],$id.' replay same row');
  persistenceDenied(fn()=>Store::save($db,$t,$u,$p,$id,$data+['acceptance_variant'=>1],$key,'en',$urlId),'IDEMPOTENCY_CONFLICT');
  persistenceDenied(fn()=>Store::get($db,$t,$otherUser,$p,$rid),'LOCAL_REPORT_NOT_FOUND');
  persistenceDenied(fn()=>Store::get($db,$t,$u,$sameTenantProject,$rid),'LOCAL_REPORT_NOT_FOUND');
  persistenceDenied(fn()=>Store::get($db,$otherTenant,$otherUser,$foreignProject,$rid),'LOCAL_REPORT_NOT_FOUND');
  persistenceDenied(fn()=>Store::save($db,$otherTenant,$otherUser,$foreignProject,$id,$data,bin2hex(random_bytes(16)),'en',$urlId),'FORBIDDEN');
  $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  persistenceDenied(fn()=>Store::get($db,$t,$u,$p,$rid),'FORBIDDEN');
  persistenceDenied(fn()=>Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$urlId),'FORBIDDEN');
  $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  $repeat=Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$urlId)['report_id'];$again=Store::get($db,$t,$u,$p,$repeat);
  persistenceAssert($repeat!==$rid&&($id==='history'?$again['result']['metrics']['records']===$r['result']['metrics']['records']+1:$again['result']['metrics']===$r['result']['metrics']),$id.' persisted reanalysis');
  $ledger[$id]=['persistence'=>'PASS','idempotency_and_conflict'=>'PASS','other_user_same_project'=>'DENIED','other_project_same_tenant'=>'DENIED','other_tenant'=>'DENIED','foreign_saved_url'=>'DENIED','revoked_read_and_write'=>'DENIED','repeat_analysis'=>'PASS','fully_accepted'=>false];
  $db->prepare('DELETE FROM service_alerts WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM service_runs WHERE id IN (?,?)')->execute([$rid,$repeat]);
 }
 // Shared 60/10min storage budget: every service must reject the61st fresh request.
 for($i=1;$i<60;$i++)Store::save($db,$t,$u,$p,'history',[],bin2hex(random_bytes(16)),'en',$urlId);
 foreach($fixture['cases'] as $id=>$case){$data=$case['input'];if(in_array($id,['reports','fix_verification'],true))$data['report_id']=$baseline;persistenceDenied(fn()=>Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$urlId),'LOCAL_ANALYSIS_RATE_LIMIT');$ledger[$id]['shared_request_rate_limit']='PASS';}
 $out=dirname(__DIR__,2).'/verification/crawl-locales-2026-11-03';if(!is_dir($out))mkdir($out,0775,true);
 file_put_contents($out.'/crawl-persistence.json',json_encode(['checks'=>$checks,'services'=>$ledger,'scope'=>'Disposable local MySQL only; no real user data or provider calls'],JSON_PRETTY_PRINT));echo "PASS $checks MySQL assertions across5 crawl services\n";
}finally{
 foreach($projects as $project){foreach(['service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 foreach($tenants as $tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 foreach($users as $user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 foreach($tenants as $tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
