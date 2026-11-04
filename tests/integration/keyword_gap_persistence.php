<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=AIVisiory\Infrastructure\Db::connect();
$base=json_decode(file_get_contents(__DIR__.'/../fixtures/semantic_acceptance_20261103/services.json'),true,512,JSON_THROW_ON_ERROR);
$fixture=['url'=>'https://example.org/a','html_baseline'=>$base['html_baseline'],'cases'=>[]];$negative=[];
$period=['start'=>'2026-10-01','end'=>'2026-10-31'];
$words=[['keyword'=>'red shoe','volume'=>0],['keyword'=>'red shoe sale'],['keyword'=>'shoe sale'],['keyword'=>'blue hat','volume'=>100,'difficulty'=>50,'intent'=>'commercial']];
$pages=[['url'=>$fixture['url'],'keywords'=>['red shoe']],['url'=>'https://competitor.example/a','keywords'=>['red shoe','hiking','hiking','Boots']],['url'=>'https://competitor.example/b','keywords'=>['hiking','packs']]];
foreach(['keyword_research','keyword_recommendations'] as $service){
 $fixture['cases'][$service]=['service'=>$service,'input'=>$period+['rows'=>$words],'expected_paths'=>['metrics.keywords'=>4,'metrics.clusters'=>2,'detail.period.start'=>'2026-10-01']];
 $negative[$service]=['service'=>$service,'input'=>$period+['rows'=>[['keyword'=>'Red shoe'],['keyword'=>' red shoe ']]],'error'=>'DUPLICATE_KEYWORD'];
}
foreach(['competitor_analysis','content_gaps'] as $service){
 $fixture['cases'][$service]=['service'=>$service,'input'=>$period+['pages'=>$pages],'expected_paths'=>['metrics.pages'=>3,'metrics.competitor_pages'=>2,'metrics.missing_terms'=>3,'detail.gap_evidence.0.keyword'=>'hiking','detail.gap_evidence.0.competitor_pages'=>2,'detail.period.start'=>'2026-10-01']];
 $negative[$service]=['service'=>$service,'input'=>$period+['pages'=>[$pages[0]]],'error'=>'OWN_AND_COMPETITOR_EVIDENCE_REQUIRED'];
}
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
 foreach($fixture['cases'] as $caseName=>$case){$id=$case['service'];
  $data=$case['input'];if(in_array($id,['reports','fix_verification'],true))$data['report_id']=$baseline;
  $key=bin2hex(random_bytes(16));$saved=Store::save($db,$t,$u,$p,$id,$data,$key,'en',$urlId);$rid=$saved['report_id'];$r=Store::get($db,$t,$u,$p,$rid);
  persistenceAssert($r['result']['service']===$id&&$r['result']['project_id']===$p,$id.' actual persistence');
  foreach($case['expected_paths'] as $path=>$expected){$value=$r['result'];foreach(explode('.',$path) as $part){if(!is_array($value)||!array_key_exists($part,$value))throw new RuntimeException($caseName.' missing path '.$path);$value=$value[$part];}persistenceAssert($value===$expected,$caseName.' persisted '.$path);}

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
  $ledger[$caseName]=['persistence'=>'PASS','idempotency_and_conflict'=>'PASS','other_user_same_project'=>'DENIED','other_project_same_tenant'=>'DENIED','other_tenant'=>'DENIED','foreign_saved_url'=>'DENIED','revoked_read_and_write'=>'DENIED','repeat_analysis'=>'PASS','fully_accepted'=>false];
  $db->prepare('DELETE FROM service_alerts WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM service_runs WHERE id IN (?,?)')->execute([$rid,$repeat]);
 }
 foreach($negative as $name=>$case){$count=(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();try{Store::save($db,$t,$u,$p,$case['service'],$case['input'],bin2hex(random_bytes(16)),'en',$urlId);throw new LogicException('invalid stored '.$name);}catch(InvalidArgumentException $e){persistenceAssert($e->getMessage()===$case['error'],$name.' expected error');}persistenceAssert(!$db->inTransaction()&&(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn()===$count,$name.' no partial persistence');}
 // Shared 60/10min storage budget: every service must reject the61st fresh request.
 for($i=1;$i<60;$i++)Store::save($db,$t,$u,$p,'history',[],bin2hex(random_bytes(16)),'en',$urlId);
 foreach($fixture['cases'] as $caseName=>$case){$id=$case['service'];$data=$case['input'];if(in_array($id,['reports','fix_verification'],true))$data['report_id']=$baseline;persistenceDenied(fn()=>Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$urlId),'LOCAL_ANALYSIS_RATE_LIMIT');$ledger[$caseName]['shared_request_rate_limit']='PASS';}
 $out=dirname(__DIR__,2).'/verification/keyword-gap-acceptance-2026-11-04';if(!is_dir($out))mkdir($out,0775,true);
 file_put_contents($out.'/persistence.json',json_encode(['checks'=>$checks,'services'=>$ledger,'scope'=>'Disposable local MySQL only; no real user data or provider calls'],JSON_PRETTY_PRINT));echo "PASS $checks MySQL assertions across4 keyword/gap cases\n";
}finally{
 foreach($projects as $project){foreach(['service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 foreach($tenants as $tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 foreach($users as $user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 foreach($tenants as $tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
