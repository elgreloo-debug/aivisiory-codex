<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImport.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\ServiceWorkbench\{Store,BatchImport as B};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=Db::connect();if((int)$db->query('SELECT COUNT(*) FROM service_import_sessions')->fetchColumn()!==0)exit(77);$t=$u=$other=$p=$foreign=0;$n=0;$tag=bin2hex(random_bytes(8));
function gr(bool $v,string $label):void{global $n;$n++;if(!$v)throw new RuntimeException($label);}
function grDenied(callable $f,string $error):void{try{$f();throw new LogicException('unexpected access');}catch(RuntimeException|DomainException $e){gr($e->getMessage()===$error,'expected '.$error);}}
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['graph-retention fixture '.$tag]);$t=(int)$db->lastInsertId();
 foreach(['owner','other'] as $which){$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$which.'-'.$tag.'@example.invalid']);if($which==='owner')$u=(int)$db->lastInsertId();else $other=(int)$db->lastInsertId();}
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner'),(?,?,'member')")->execute([$t,$u,$t,$other]);
 foreach(['graph.example','foreign.example'] as $host){$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,$host]);$id=(int)$db->lastInsertId();if(!$p)$p=$id;else $foreign=$id;$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$id,$u]);}
 $input=['site_graph'=>json_decode(file_get_contents(__DIR__.'/../fixtures/site_graph_20261105/graph.json'),true)['input']];$key=bin2hex(random_bytes(16));
 $saved=Store::save($db,$t,$u,$p,'technical_seo',$input,$key);$rid=$saved['report_id'];$r=Store::get($db,$t,$u,$p,$rid);gr($r['result']['metrics']['zero_inlink_pages']===1,'persisted exact orphan total');gr(count($r['result']['detail']['site_graph_factor_observations'])===7,'seven persisted observations');
 gr(Store::save($db,$t,$u,$p,'technical_seo',$input,$key)['replayed']===true,'same-key replay');$changed=$input;$changed['site_graph']['inventory_complete']=false;grDenied(fn()=>Store::save($db,$t,$u,$p,'technical_seo',$changed,$key),'IDEMPOTENCY_CONFLICT');
 grDenied(fn()=>Store::get($db,$t,$other,$p,$rid),'FORBIDDEN');grDenied(fn()=>Store::get($db,$t,$u,$foreign,$rid),'LOCAL_REPORT_NOT_FOUND');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);grDenied(fn()=>Store::get($db,$t,$u,$p,$rid),'FORBIDDEN');$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
 $repeat=Store::save($db,$t,$u,$p,'technical_seo',$input,bin2hex(random_bytes(16)));gr($repeat['report_id']!==$rid,'new analysis preserves original');gr(Store::get($db,$t,$u,$p,$rid)['result']===$r['result'],'original immutable');
 $s=B::create($db,$t,$u,$p,'gsc',['start'=>'2026-10-01','end'=>'2026-10-31'],bin2hex(random_bytes(16)));$db->prepare('UPDATE service_import_sessions SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 40 DAY) WHERE id=?')->execute([$s['id']]);
 $db->prepare("INSERT INTO data_legal_holds(scope,subject_id,tenant_id,reason_code,created_by_admin_id) VALUES('PROJECT',?,?,'OPERATOR_REVIEW',1)")->execute([$p,$t]);
 $before=B::retentionPreview($db,30);B::expire($db,100);$q=$db->prepare('SELECT state FROM service_import_sessions WHERE id=?');$q->execute([$s['id']]);gr($q->fetchColumn()==='OPEN','legal hold blocks expiry');
 $db->prepare("DELETE FROM data_legal_holds WHERE scope='PROJECT' AND subject_id=? AND tenant_id=?")->execute([$p,$t]);
 $preview=B::retentionPreview($db,30);gr($preview['deletes_data']===false&&$preview['expirable']===$before['expirable']+1,'preview same eligibility, no mutation');
 B::expire($db,100);$q->execute([$s['id']]);gr($q->fetchColumn()==='EXPIRED','explicit expiry');
 $events=$db->prepare("SELECT action,result_json FROM data_deletion_events WHERE tenant_id=? AND subject_id=? AND action IN ('IMPORT_EXPIRED','IMPORT_METADATA_PURGED') ORDER BY id");$events->execute([$t,$p]);$e=$events->fetchAll();gr(count($e)===1&&$e[0]['action']==='IMPORT_EXPIRED','expiry audit persisted');gr(json_decode($e[0]['result_json'],true)['session_id']===$s['id'],'audit subject');B::expire($db,100);$events->execute([$t,$p]);gr(count($events->fetchAll())===1,'no-op has no duplicate audit');
 B::purgeTerminalMetadata($db,30,100);$q->execute([$s['id']]);gr($q->fetchColumn()===false,'terminal metadata removed');$events->execute([$t,$p]);$e=$events->fetchAll();gr(count($e)===2&&$e[1]['action']==='IMPORT_METADATA_PURGED','purge retained separate audit');gr(Store::get($db,$t,$u,$p,$rid)['result']===$r['result'],'ordinary report not purged');
 $report=['status'=>'PASS','assertions'=>$n,'scope'=>'Own disposable fixtures only: graph save/replay/ACL/revocation, retention preview, legal hold, idempotent audit and retained ordinary reports. Not full lifecycle acceptance.'];$out=getenv('AIVISIORY_GRAPH_OUT');if($out){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file($out.'/receipt.json'))throw new RuntimeException('INVALID_OUTPUT');file_put_contents($out.'/persistence-retention.json',json_encode($report,JSON_PRETTY_PRINT)."\n");}echo json_encode($report)."\n";
}finally{
 if($t){$db->prepare('DELETE FROM data_deletion_events WHERE tenant_id=?')->execute([$t]);$db->prepare('DELETE FROM data_legal_holds WHERE tenant_id=?')->execute([$t]);}
 foreach([$p,$foreign] as $project)if($project){foreach(['service_import_sessions','service_runs','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($t)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$t]);foreach([$u,$other] as $user)if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);if($t)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);
}
