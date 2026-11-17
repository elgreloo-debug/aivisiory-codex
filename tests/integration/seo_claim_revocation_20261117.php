<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Seo/SeoJobQueue.php';
use AIVisiory\Seo\SeoJobQueue as Q;
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$u=$f->user;$n=0;$url=0;
function scr(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 if((int)$db->query("SELECT COUNT(*) FROM seo_jobs WHERE status IN ('queued','running')")->fetchColumn()!==0)throw new RuntimeException('IDLE_DISPOSABLE_SEO_QUEUE_REQUIRED');
 $address='https://example.invalid/seo-claim-'.bin2hex(random_bytes(5));$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$address,hash('sha256',$address,true)]);$url=(int)$db->lastInsertId();
 foreach(['project_memberships','tenant_memberships'] as $membership){
  $id=Q::enqueue($db,$f->tenant,$p,$url,$u);$q=$db->prepare('SELECT * FROM seo_jobs WHERE id=?');$q->execute([$id]);$before=$q->fetch(PDO::FETCH_ASSOC);
  $where=$membership==='project_memberships'?'tenant_id=? AND user_id=? AND project_id=?':'tenant_id=? AND user_id=?';$args=[$f->tenant,$u];if($membership==='project_memberships')$args[]=$p;
  $db->prepare('UPDATE '.$membership.' SET revoked_at=UTC_TIMESTAMP() WHERE '.$where)->execute($args);
  scr(Q::claim($db,bin2hex(random_bytes(32)))===null,'revoked job must not be claimed');$q->execute([$id]);scr($q->fetch(PDO::FETCH_ASSOC)===$before,'revoked job retains queue state,attempts and lease');scr(!$db->inTransaction(),'claim closes transaction');
  // An unauthorized older job must not starve a later authorized job.
  $db->prepare('INSERT INTO seo_jobs(tenant_id,project_id,url_id,user_id) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,$f->other]);$peer=(int)$db->lastInsertId();
  $token=bin2hex(random_bytes(32));$claimed=Q::claim($db,$token);scr((int)($claimed['id']??0)===$peer,'active peer selected after revoked candidate');Q::finish($db,$peer,$token,null,'TEST_ONLY');
  $db->prepare('UPDATE '.$membership.' SET revoked_at=NULL WHERE '.$where)->execute($args);
  $token=bin2hex(random_bytes(32));$claimed=Q::claim($db,$token);scr((int)($claimed['id']??0)===$id,'restoration claims original queued job');scr((int)$claimed['attempts']===1,'denial did not consume attempt');
  $db->beginTransaction();try{Q::assertLease($db,$id,$token);Q::finish($db,$id,$token,null,'TEST_ONLY');$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  try{Q::finish($db,$id,$token,null,'TEST_ONLY');throw new LogicException('STALE_FINISH');}catch(RuntimeException $e){scr($e->getMessage()==='JOB_LEASE_LOST','stale token remains fenced');}
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'pilot'=>getenv('AIVISIORY_PILOT_LIMITS'),'scope'=>'Actual queue claims only,no network fetch;tenant/project revocation,skip without starvation,restoration,attempt preservation,lease fencing']).PHP_EOL;
}finally{if($db->inTransaction())$db->rollBack();$db->prepare('DELETE FROM seo_jobs WHERE project_id=?')->execute([$p]);if($url)$db->prepare('DELETE FROM project_urls WHERE id=?')->execute([$url]);$f->cleanup();}
