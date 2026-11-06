<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/ProjectErasure.php';
require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';
use AIVisiory\ServiceWorkbench\LargeDataset as D;
use AIVisiory\DataLifecycle\{ProjectErasure as P,AccountErasure as A};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;[$p,$other]=$f->projects;$n=0;putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
function ll(bool $v,string $label):void{global $n;$n++;if(!$v)throw new RuntimeException($label);}
try{
 $m=['start'=>'2026-10-01','end'=>'2026-10-31'];$hash=str_repeat('a',64);$row=['date'=>'2026-10-20','query'=>'lifecycle','url'=>'https://example.org/a','clicks'=>1,'impressions'=>2,'position'=>3];
 $s=D::create($db,$t,$u,$p,'gsc',$m,$hash,bin2hex(random_bytes(16)));D::append($db,$t,$u,$p,$s['id'],0,[$row]);
 $plan=P::preview($db,$t,$u,$p);ll(in_array('OPEN_IMPORTS',$plan['blocked'],true)&&$plan['open_imports']===1,'open large dataset blocks purge');ll($plan['delete_counts']['large_datasets']===1&&$plan['delete_counts']['large_dataset_rows']===1&&$plan['delete_counts']['large_dataset_chunks']===1,'preview includes retained child rows and chunks');
 ll(in_array('ACTIVE_WORK',A::preview($db,$u)['blocked'],true),'open dataset blocks account closure');D::finish($db,$t,$u,$p,$s['id'],1,1,$hash);ll(!in_array('ACTIVE_WORK',A::preview($db,$u)['blocked'],true),'completed dataset no longer active work');
 $second=D::create($db,$t,$u,$other,'gsc',$m,$hash,bin2hex(random_bytes(16)));D::append($db,$t,$u,$other,$second['id'],0,[$row]);D::finish($db,$t,$u,$other,$second['id'],1,1,$hash);
 $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$p]);$plan=P::preview($db,$t,$u,$p);ll($plan['blocked']===[],'reviewed schema permits confirmed archived-project purge');
 $db->prepare("INSERT INTO data_legal_holds(scope,subject_id,tenant_id,reason_code,created_by_admin_id) VALUES('PROJECT',?,?,'OPERATOR_REVIEW',1)")->execute([$p,$t]);$held=P::preview($db,$t,$u,$p);ll(in_array('LEGAL_HOLD',$held['blocked'],true),'hold covers retained large dataset');
 try{P::purge($db,$t,$u,$p,'large.example',$held['sha256'],bin2hex(random_bytes(16)));throw new LogicException('held project deleted');}catch(DomainException $e){ll($e->getMessage()==='DELETION_BLOCKED','held purge refused');}
 $db->prepare('DELETE FROM data_legal_holds WHERE tenant_id=? AND subject_id=?')->execute([$t,$p]);$plan=P::preview($db,$t,$u,$p);$key=bin2hex(random_bytes(16));P::purge($db,$t,$u,$p,'large.example',$plan['sha256'],$key);
 $q=$db->prepare('SELECT COUNT(*) FROM large_dataset_rows WHERE dataset_id=?');$q->execute([$s['id']]);ll((int)$q->fetchColumn()===0,'project purge cascades retained rows');ll(D::summary($db,$t,$u,$other,$second['id'])['rows']===1,'other project dataset preserved');ll(P::purge($db,$t,$u,$p,'large.example',$plan['sha256'],$key)['replayed']===true,'confirmed purge replay does not duplicate work');
 echo json_encode(['status'=>'PASS','assertions'=>$n])."\n";
}finally{$f->cleanup();}
