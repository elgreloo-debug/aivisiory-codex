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
B::cancel($db,$t,$u,$p,$id);
ensureImport(B::status($db,$t,$u,$p,$id)['state']==='CANCELLED','cancel persisted');
echo "PASS: MySQL BatchImport create/replay, chunk/replay, atomic rejection, project isolation, revocation, cancellation\n";
