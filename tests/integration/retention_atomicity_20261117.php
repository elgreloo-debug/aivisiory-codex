<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImport.php';
require_once __DIR__.'/../../src/DataLifecycle/LegalHold.php';
use AIVisiory\ServiceWorkbench\BatchImport as B;
use AIVisiory\DataLifecycle\LegalHold as H;
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$admin=0;$constraint=null;$n=0;
function rat(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
function retentionSnapshot(PDO $db,int $p):array{$out=[];foreach(['service_import_sessions','service_import_chunks','service_import_row_keys'] as $t){$sql=$t==='service_import_sessions'?'SELECT * FROM '.$t.' WHERE project_id=? ORDER BY id':'SELECT c.* FROM '.$t.' c JOIN service_import_sessions s ON s.id=c.session_id WHERE s.project_id=? ORDER BY c.session_id';$q=$db->prepare($sql);$q->execute([$p]);$out[$t]=$q->fetchAll(PDO::FETCH_ASSOC);}return $out;}
try{
 // Cleanup APIs are global: refuse to run if another eligible session could be affected.
 $before=B::retentionPreview($db,30);rat($before['expirable']===0&&$before['purgeable']===0,'no preexisting cleanup candidates');
 $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'test','test','operator')")->execute(['retention-'.bin2hex(random_bytes(6)).'@example.invalid']);$admin=(int)$db->lastInsertId();$operator=['platform_admin_id'=>$admin,'platform_role'=>'operator','platform_2fa'=>true,'platform_authenticated_at'=>time()];
 $meta=['start'=>'2026-10-01','end'=>'2026-10-31'];$row=['date'=>'2026-10-20','query'=>'retention','url'=>'https://example.invalid/','device'=>'mobile','country'=>'ukr','clicks'=>1,'impressions'=>10,'position'=>3];$ids=[];
 for($i=0;$i<2;$i++){$s=B::create($db,$f->tenant,$u,$p,'gsc',$meta,bin2hex(random_bytes(16)));B::append($db,$f->tenant,$u,$p,$s['id'],0,['rows'=>[$row]]);$ids[]=$s['id'];}
 foreach($ids as $i=>$id)$db->prepare('UPDATE service_import_sessions SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? HOUR) WHERE id=?')->execute([2-$i,$id]);
 $snapshot=retentionSnapshot($db,$p);rat(B::retentionPreview($db,30)['expirable']===2,'dryrun eligible count');rat(retentionSnapshot($db,$p)===$snapshot,'dryrun no writes');
 $hold=H::set($db,$operator,'PROJECT',$p,'LEGAL_REQUEST');rat(B::retentionPreview($db,30)['expirable']===0,'held sessions excluded from preview');rat(B::expire($db,1)['expired']===0,'hold blocks actual expiry');rat(retentionSnapshot($db,$p)===$snapshot,'hold preserves input and chunks');H::release($db,$operator,$hold);
 $constraint='retention_audit_'.bin2hex(random_bytes(5));$db->exec('ALTER TABLE data_deletion_events ADD CONSTRAINT '.$constraint." CHECK (NOT(scope='PROJECT' AND subject_id=".$p." AND action='IMPORT_EXPIRED'))");
 try{B::expire($db,1);throw new LogicException('AUDIT_FAILURE_IGNORED');}catch(PDOException $e){rat((int)($e->errorInfo[1]??0)===3819,'injected audit failure');}
 rat(!$db->inTransaction()&&retentionSnapshot($db,$p)===$snapshot,'audit failure rolls back data removal');$db->exec('ALTER TABLE data_deletion_events DROP CHECK '.$constraint);$constraint=null;
 rat(B::expire($db,1)['expired']===1,'expiry respects limit1');rat(B::retentionPreview($db,30)['expirable']===1,'one eligible remains');rat(B::expire($db,1)['expired']===1&&B::expire($db,1)['expired']===0,'expiry completes once and replay no-op');
 $q=$db->prepare("SELECT COUNT(*) FROM data_deletion_events WHERE tenant_id=? AND subject_id=? AND action='IMPORT_EXPIRED'");$q->execute([$f->tenant,$p]);rat((int)$q->fetchColumn()===2,'successful expiry audited once per session');
 $db->prepare('UPDATE service_import_sessions SET created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 31 DAY) WHERE id=?')->execute([$ids[0]]);
 $complete=B::create($db,$f->tenant,$u,$p,'gsc',$meta,bin2hex(random_bytes(16)));B::append($db,$f->tenant,$u,$p,$complete['id'],0,['rows'=>[$row]]);$done=B::finish($db,$f->tenant,$u,$p,$complete['id'],1,1);$db->prepare('UPDATE service_import_sessions SET created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 90 DAY) WHERE id=?')->execute([$complete['id']]);
 rat(B::retentionPreview($db,30)['purgeable']===1,'only old terminal metadata eligible');$hold=H::set($db,$operator,'PROJECT',$p,'LEGAL_REQUEST');rat(B::purgeTerminalMetadata($db,30,1)['purged']===0,'hold blocks metadata purge');H::release($db,$operator,$hold);
 rat(B::purgeTerminalMetadata($db,30,1)['purged']===1&&B::purgeTerminalMetadata($db,30,1)['purged']===0,'terminal purge bounded and idempotent');
 $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE id=?');$q->execute([$done['report_id']]);rat((int)$q->fetchColumn()===1,'completed report preserved');$q=$db->prepare('SELECT COUNT(*) FROM service_import_sessions WHERE id IN (?,?)');$q->execute([$ids[1],$complete['id']]);rat((int)$q->fetchColumn()===2,'recent terminal and old completed metadata preserved');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own fixtures only;dryrun/legalhold/bounded expiry and purge/audit rollback/idempotency/completed report exceptions;no schedule enabled']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();if($constraint)$db->exec('ALTER TABLE data_deletion_events DROP CHECK '.$constraint);
 $db->prepare('DELETE FROM service_import_sessions WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();if($admin)$db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);
}
