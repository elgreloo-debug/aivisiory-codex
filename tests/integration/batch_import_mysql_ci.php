<?php
declare(strict_types=1);
/** Disposable MySQL integration: real BatchImport API, ACL, replay and rollback. */
if(getenv('AIV_TEST_ISOLATED_SCHEMA')!=='YES')throw new RuntimeException('ISOLATED_SCHEMA_REQUIRED');
$dsn=(string)getenv('AIV_TEST_MYSQL_DSN');
if(!str_contains($dsn,'dbname=aivisiory_import_ci'))throw new RuntimeException('IMPORT_SCHEMA_REQUIRED');
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImport.php';
$db=new PDO($dsn,(string)getenv('AIV_TEST_MYSQL_USER'),(string)getenv('AIV_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
use AIVisiory\ServiceWorkbench\BatchImport as B;
function ensureImport(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function expectImport(callable $fn,string $error):void {
 try{$fn();}catch(DomainException|RuntimeException|InvalidArgumentException $e){ensureImport($e->getMessage()===$error,'wrong rejection: '.$e->getMessage());return;}
 throw new RuntimeException('accepted: '.$error);
}
$tag=bin2hex(random_bytes(8));
$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['import-ci-'.$tag]);$t=(int)$db->lastInsertId();
$db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['import-'.$tag.'@example.invalid']);$u=(int)$db->lastInsertId();
$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);
$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();
$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);
$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'second.example.org']);$p2=(int)$db->lastInsertId();
$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p2,$u]);
$meta=['start'=>'2026-10-01','end'=>'2026-10-31','_source_context'=>['property'=>'sc-domain:example.org','timezone'=>'UTC','filters'=>[],'sampled'=>false,'complete'=>true]];
$key=bin2hex(random_bytes(16));
$s=B::create($db,$t,$u,$p,'gsc',$meta,$key,'ru');$id=$s['id'];
ensureImport($s['state']==='OPEN'&&$s['rows']===0,'create persisted');
ensureImport(B::create($db,$t,$u,$p,'gsc',$meta,$key,'ru')['replayed']===true,'create replay');
expectImport(fn()=>B::create($db,$t,$u,$p,'gsc',array_replace($meta,['end'=>'2026-10-30']),$key,'ru'),'IMPORT_REPLAY_CONFLICT');
expectImport(fn()=>B::status($db,$t,$u,$p2,$id),'IMPORT_NOT_FOUND');
$row=['date'=>'2026-10-20','query'=>'test query','url'=>'https://example.org/','device'=>'mobile','country'=>'ukr','clicks'=>2,'impressions'=>10,'position'=>4];
$one=B::append($db,$t,$u,$p,$id,0,['rows'=>[$row]]);
ensureImport($one['rows']===1&&$one['next_sequence']===1,'chunk persisted');
ensureImport(B::append($db,$t,$u,$p,$id,0,['rows'=>[$row]])['replayed']===true,'chunk replay');
$changed=$row;$changed['clicks']=3;
expectImport(fn()=>B::append($db,$t,$u,$p,$id,0,['rows'=>[$changed]]),'IMPORT_REPLAY_CONFLICT');
expectImport(fn()=>B::append($db,$t,$u,$p,$id,2,['rows'=>[$changed]]),'IMPORT_SEQUENCE_CONFLICT');
expectImport(fn()=>B::append($db,$t,$u,$p,$id,1,['rows'=>[$row]]),'DUPLICATE_IMPORT_ROW');
$st=B::status($db,$t,$u,$p,$id);
ensureImport($st['rows']===1&&$st['next_sequence']===1,'failed chunk atomic rollback');
$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$t,$p,$u]);
expectImport(fn()=>B::status($db,$t,$u,$p,$id),'FORBIDDEN');
expectImport(fn()=>B::append($db,$t,$u,$p,$id,1,['rows'=>[$changed]]),'FORBIDDEN');
$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$t,$p,$u]);
$st=B::status($db,$t,$u,$p,$id);
ensureImport($st['rows']===1&&$st['next_sequence']===1,'revocation left import unchanged');
$done=B::finish($db,$t,$u,$p,$id,1,1);
$rid=(int)$done['report_id'];
ensureImport($rid>0&&$done['state']==='COMPLETED','finish saved report');
ensureImport(B::finish($db,$t,$u,$p,$id,1,1)['replayed']===true,'finish idempotent');
$report=\AIVisiory\ServiceWorkbench\Store::get($db,$t,$u,$p,$rid);
$metrics=$report['result']['metrics'];
ensureImport($metrics['clicks']===2&&$metrics['impressions']===10&&abs($metrics['ctr']-0.2)<0.000001&&abs($metrics['position']-4)<0.000001,'independent GSC aggregate oracle');
ensureImport($report['result']['source']==='USER_IMPORTED'&&$report['result']['input_provenance']['independently_verified']===false,'source truth preserved');
$evidence=$report['result']['detail']['imported_metric_evidence']??[];
ensureImport(count($evidence)===1&&$evidence[0]['code']==='IMPORTED_GSC_CTR'&&$evidence[0]['certified_factor']===false&&abs($evidence[0]['value']-0.2)<0.000001,'derived observation and verification recommendation');
ensureImport($report['result']['detail']['imported_metric_evidence_certified_factors']===0,'no false factor certification');
ensureImport(is_string($evidence[0]['recommended_next_step'])&&$evidence[0]['recommended_next_step']!=='','verification next step available');
ensureImport($report['result']['recommendations']===[]&&$report['result']['checks']===[],'import does not fabricate factors or recommendations');
$history=\AIVisiory\ServiceWorkbench\Store::page($db,$t,$u,$p);
ensureImport($history['total']===1&&(int)$history['items'][0]['id']===$rid,'history shows saved import');
expectImport(fn()=>\AIVisiory\ServiceWorkbench\Store::get($db,$t,$u,$p2,$rid),'LOCAL_REPORT_NOT_FOUND');
$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$t,$p,$u]);
expectImport(fn()=>\AIVisiory\ServiceWorkbench\Store::get($db,$t,$u,$p,$rid),'FORBIDDEN');
$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$t,$p,$u]);
ensureImport((int)\AIVisiory\ServiceWorkbench\Store::get($db,$t,$u,$p,$rid)['id']===$rid,'history restored after authorization');
$second=B::create($db,$t,$u,$p,'gsc',$meta,bin2hex(random_bytes(16)),'ru');
B::cancel($db,$t,$u,$p,$second['id']);
ensureImport(B::status($db,$t,$u,$p,$second['id'])['state']==='CANCELLED','cancel persisted');
echo "PASS: MySQL import lifecycle, aggregate oracle, history, replay, revocation, truthful no-factor limits\n";
