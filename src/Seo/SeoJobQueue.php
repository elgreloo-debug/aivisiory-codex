<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Services/ProjectQueueLimits.php';
final class SeoJobQueue {
 /** Recheck current membership before returning even an existing active job. */
 private static function assertActiveMembership(\PDO $db,int $tenant,int $project,int $user):void {
  $q=$db->prepare('SELECT 1 FROM project_memberships pm JOIN tenant_memberships tm ON tm.tenant_id=pm.tenant_id AND tm.user_id=pm.user_id JOIN projects p ON p.id=pm.project_id AND p.tenant_id=pm.tenant_id WHERE pm.tenant_id=:t AND pm.project_id=:p AND pm.user_id=:u AND pm.revoked_at IS NULL AND tm.revoked_at IS NULL AND p.archived_at IS NULL LIMIT 1 FOR UPDATE');
  $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$user]);
  if(!$q->fetchColumn())throw new \RuntimeException('FORBIDDEN');
 }
 public static function enqueue(\PDO $db,int $tenant,int $project,int $url,int $user):int {
  if(min($tenant,$project,$url,$user)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $gate=\AIVisiory\Services\ProjectQueueLimits::begin($db,'seo',$project);
  try {
   // Serialize enqueue operations on the stable URL row (not on an absent job row).
   $lock=$db->prepare('SELECT id FROM project_urls WHERE id=:u AND project_id=:p AND tenant_id=:t FOR UPDATE');
   $lock->execute(['u'=>$url,'p'=>$project,'t'=>$tenant]);
   if(!$lock->fetchColumn())throw new \RuntimeException('FORBIDDEN');
   self::assertActiveMembership($db,$tenant,$project,$user);
   $q=$db->prepare("SELECT id FROM seo_jobs WHERE tenant_id=:t AND project_id=:p AND url_id=:u AND status IN ('queued','running') ORDER BY id DESC LIMIT 1 FOR UPDATE");
   $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$url]);$existing=$q->fetchColumn();
   if($existing){$db->commit();return (int)$existing;}
   \AIVisiory\Services\ProjectQueueLimits::capacity($db,'seo',$project,false);$q=$db->prepare('INSERT INTO seo_jobs (tenant_id,project_id,url_id,user_id) SELECT :t,:p,:u,:actor FROM project_urls pu WHERE pu.id=:uid AND pu.project_id=:pid AND pu.tenant_id=:tid LIMIT 1');
   $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$url,'actor'=>$user,'uid'=>$url,'pid'=>$project,'tid'=>$tenant]);
   if($q->rowCount()!==1)throw new \RuntimeException('FORBIDDEN');
   $id=(int)$db->lastInsertId();$db->commit();return $id;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{\AIVisiory\Services\ProjectQueueLimits::release($db,$gate);}
 }
 /** Single transaction: serialize on URL row, deduplicate, reserve all quotas, create job.
  * Caller must have checked project access; membership is rechecked by INSERT. */
 public static function enqueueLimited(\PDO $db,int $tenant,int $project,int $url,int $user):int {
  if(min($tenant,$project,$url,$user)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  if($db->inTransaction())throw new \LogicException('ENQUEUE_TRANSACTION_NESTING');
  $gate=\AIVisiory\Services\ProjectQueueLimits::begin($db,'seo',$project);
  try {
   $q=$db->prepare('SELECT id FROM project_urls WHERE id=:u AND project_id=:p AND tenant_id=:t FOR UPDATE');
   $q->execute(['u'=>$url,'p'=>$project,'t'=>$tenant]);
   if(!$q->fetchColumn())throw new \RuntimeException('FORBIDDEN');
   self::assertActiveMembership($db,$tenant,$project,$user);
   $q=$db->prepare("SELECT id FROM seo_jobs WHERE tenant_id=:t AND project_id=:p AND url_id=:u AND status IN ('queued','running') ORDER BY id DESC LIMIT 1 FOR UPDATE");
   $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$url]);$existing=$q->fetchColumn();
   if($existing){$db->commit();return (int)$existing;}
   PageCheckLimiter::reserve($db,$tenant,$user,$url);
   \AIVisiory\Services\ProjectQueueLimits::capacity($db,'seo',$project,false);$q=$db->prepare('INSERT INTO seo_jobs (tenant_id,project_id,url_id,user_id) SELECT :t,:p,:u,:actor FROM project_urls pu WHERE pu.id=:uid AND pu.project_id=:pid AND pu.tenant_id=:tid LIMIT 1');
   $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$url,'actor'=>$user,'uid'=>$url,'pid'=>$project,'tid'=>$tenant]);
   if($q->rowCount()!==1)throw new \RuntimeException('FORBIDDEN');
   $id=(int)$db->lastInsertId();$db->commit();return $id;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{\AIVisiory\Services\ProjectQueueLimits::release($db,$gate);}
 }
 /** Return existing active job without creating a new request or consuming quota. */
 public static function activeJob(\PDO $db,int $tenant,int $project,int $url):?int {
  if(min($tenant,$project,$url)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $q=$db->prepare("SELECT id FROM seo_jobs WHERE tenant_id=:t AND project_id=:p AND url_id=:u AND status IN ('queued','running') ORDER BY id DESC LIMIT 1");
  $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$url]);
  $id=$q->fetchColumn();return $id===false?null:(int)$id;
 }
 /** Atomic server-wide worker cap using MySQL advisory locks on the worker connection. */
 public static function acquireWorkerSlot(\PDO $db,int $slots=3):?string {
  if($slots<1||$slots>16)throw new \InvalidArgumentException('INVALID_WORKER_LIMIT');
  for($n=0;$n<$slots;$n++){
   $name='aivisiory_seo_worker_'.$n;
   $q=$db->prepare('SELECT GET_LOCK(:name,0)');$q->execute(['name'=>$name]);
   if((int)$q->fetchColumn()===1)return $name;
  }
  return null;
 }
 public static function releaseWorkerSlot(\PDO $db,string $name):void {
  if(!preg_match('/^aivisiory_seo_worker_([0-9]|1[0-5])$/D',$name))throw new \InvalidArgumentException('INVALID_SLOT');
  $q=$db->prepare('SELECT RELEASE_LOCK(:name)');$q->execute(['name'=>$name]);
 }
 /** Tenant-scoped aggregate, no cross-tenant information. */
 public static function summary(\PDO $db,int $tenant,int $project,int $user):array {
  $q=$db->prepare("SELECT j.status,COUNT(*) AS total FROM seo_jobs j JOIN tenant_memberships tm ON tm.tenant_id=j.tenant_id AND tm.user_id=:actor AND tm.revoked_at IS NULL JOIN project_memberships pm ON pm.tenant_id=j.tenant_id AND pm.project_id=j.project_id AND pm.user_id=tm.user_id AND pm.revoked_at IS NULL JOIN projects p ON p.id=pm.project_id AND p.tenant_id=pm.tenant_id WHERE j.tenant_id=:tenant AND j.project_id=:project GROUP BY j.status");
  $q->execute(['actor'=>$user,'tenant'=>$tenant,'project'=>$project]);
  $out=['queued'=>0,'running'=>0,'completed'=>0,'failed'=>0];
  foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row){if(array_key_exists($row['status'],$out))$out[$row['status']]=(int)$row['total'];}
  return $out;
 }
 public static function status(\PDO $db,int $tenant,int $project,int $user,int $id):?array {
  $q=$db->prepare('SELECT j.id,j.status,j.attempts,j.check_id,j.error_code,j.created_at,j.updated_at FROM seo_jobs j JOIN tenant_memberships tm ON tm.tenant_id=j.tenant_id AND tm.user_id=:actor AND tm.revoked_at IS NULL JOIN project_memberships pm ON pm.tenant_id=j.tenant_id AND pm.project_id=j.project_id AND pm.user_id=tm.user_id AND pm.revoked_at IS NULL JOIN projects p ON p.id=pm.project_id AND p.tenant_id=pm.tenant_id WHERE j.id=:id AND j.tenant_id=:t AND j.project_id=:p LIMIT 1');
  $q->execute(['actor'=>$user,'id'=>$id,'t'=>$tenant,'p'=>$project]);$row=$q->fetch(\PDO::FETCH_ASSOC);return $row?:null;
 }
 public static function claim(\PDO $db,string $token):?array {
  if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new \InvalidArgumentException('INVALID_TOKEN');
  if(\AIVisiory\ServiceWorkbench\PilotLimits::enabled())return self::claimPilot($db,$token);
  // One atomic UPDATE claims at most one eligible job. Expired leases may be retried.
  $q=$db->prepare("UPDATE seo_jobs SET status='running',attempts=attempts+1,locked_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 180 SECOND),worker_token=:token WHERE (status='queued' AND available_at<=UTC_TIMESTAMP() OR status='running' AND locked_until<UTC_TIMESTAMP()) AND attempts<3 AND ".\AIVisiory\Services\ProjectQueueLimits::seoActorSql('seo_jobs')." ORDER BY id LIMIT 1");
  $q->execute(['token'=>$token]);if($q->rowCount()!==1)return null;
  $q=$db->prepare("SELECT id,tenant_id,project_id,url_id,user_id,attempts FROM seo_jobs WHERE worker_token=:token AND status='running' LIMIT 1");$q->execute(['token'=>$token]);return $q->fetch(\PDO::FETCH_ASSOC)?:null;
 }
 private static function claimPilot(\PDO $db,string $token):?array {
  $gate=\AIVisiory\Services\ProjectQueueLimits::begin($db,'seo-claim',0);
  try{
   $q=$db->query(\AIVisiory\Services\ProjectQueueLimits::candidateSql('seo'));$id=$q->fetchColumn();
   if(!$id){$db->commit();return null;}
   $q=$db->prepare("UPDATE seo_jobs SET status='running',attempts=attempts+1,locked_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 180 SECOND),worker_token=? WHERE id=? AND status='queued' AND ".\AIVisiory\Services\ProjectQueueLimits::seoActorSql('seo_jobs')."");$q->execute([$token,$id]);if($q->rowCount()!==1)throw new \RuntimeException('JOB_CLAIM_CONFLICT');
   $q=$db->prepare('SELECT id,tenant_id,project_id,url_id,user_id,attempts FROM seo_jobs WHERE id=?');$q->execute([$id]);$job=$q->fetch(\PDO::FETCH_ASSOC);$db->commit();return $job;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{\AIVisiory\Services\ProjectQueueLimits::release($db,$gate);}
 }
 /** Parent may fence only its stopped child's token; never called on uncertain termination. */
 public static function stoppedWorker(\PDO $db,string $token,string $reason):int {
  if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!in_array($reason,['EXECUTION_TIMEOUT','WORKER_EXITED_WITHOUT_RESULT'],true))throw new \InvalidArgumentException('INVALID_WORKER_STOP');
  $q=$db->prepare("UPDATE seo_jobs SET status='failed',error_code=?,worker_token=NULL,locked_until=NULL WHERE worker_token=? AND status='running'");$q->execute([$reason,$token]);return $q->rowCount();
 }
 /** Mark abandoned exhausted leases terminal; prevent permanent 'running' entries. */
 public static function reapExhausted(\PDO $db):int {
  if(\AIVisiory\ServiceWorkbench\PilotLimits::enabled())return 0; // Expiry alone is not proof that an old process stopped.
  $q=$db->prepare("UPDATE seo_jobs SET status='failed',error_code='LEASE_EXHAUSTED',worker_token=NULL,locked_until=NULL WHERE status='running' AND locked_until<UTC_TIMESTAMP() AND attempts>=3");
  $q->execute();return $q->rowCount();
 }
 /** Lease fencing before committing a saved check; use within the same transaction as history save. */
 public static function assertLease(\PDO $db,int $id,string $token):void {
  $q=$db->prepare("SELECT id FROM seo_jobs WHERE id=:id AND worker_token=:token AND status='running' AND locked_until>UTC_TIMESTAMP() FOR UPDATE");
  $q->execute(['id'=>$id,'token'=>$token]);if(!$q->fetchColumn())throw new \RuntimeException('JOB_LEASE_LOST');
 }
 public static function finish(\PDO $db,int $id,string $token,?int $checkId,?string $error):void {
  $status=$checkId!==null?'completed':'failed';
  $q=$db->prepare("UPDATE seo_jobs SET status=:status,check_id=:check_id,error_code=:error,worker_token=NULL,locked_until=NULL WHERE id=:id AND worker_token=:token AND status='running' AND locked_until>UTC_TIMESTAMP()");
  $q->execute(['status'=>$status,'check_id'=>$checkId,'error'=>$error,'id'=>$id,'token'=>$token]);
  if($q->rowCount()!==1)throw new \RuntimeException('JOB_LEASE_LOST');
 }
 public static function isTemporary(\Throwable $e):bool {
  $code=$e->getMessage();
  if(in_array($code,['FETCH_FAILED','CURL_INIT_FAILED','JOB_LEASE_LOST'],true))return true;
  if(preg_match('/^HTTP_STATUS_(429|500|502|503|504)$/D',$code))return true;
  return false;
 }
 public static function retryOrFail(\PDO $db,int $id,string $token,int $attempts,bool $temporary=true,string $code='TEMPORARY_FAILURE'):void {
  $pilot=\AIVisiory\ServiceWorkbench\PilotLimits::enabled();$gate=null;
  if($pilot){$s=$db->prepare("SELECT project_id FROM seo_jobs WHERE id=? AND worker_token=? AND status='running'");$s->execute([$id,$token]);$project=$s->fetchColumn();if(!$project)throw new \RuntimeException('JOB_LEASE_LOST');$gate=\AIVisiory\Services\ProjectQueueLimits::begin($db,'seo',(int)$project);}
  try{
  $retry=$temporary && $attempts<3;
  if($pilot&&$retry)try{\AIVisiory\Services\ProjectQueueLimits::capacity($db,'seo',(int)$project,false);}catch(\RuntimeException $e){if($e->getMessage()!=='PROJECT_QUEUE_LIMIT')throw $e;$retry=false;$temporary=false;$code='PILOT_RETRY_QUEUE_FULL';}
  $delay=min(300,30*(2**max(0,$attempts-1)));
  $q=$db->prepare("UPDATE seo_jobs SET status=:status,available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL :delay SECOND),error_code=:error,worker_token=NULL,locked_until=NULL WHERE id=:id AND worker_token=:token AND status='running' AND locked_until>UTC_TIMESTAMP()");
  $q->execute(['status'=>$retry?'queued':'failed','error'=>$retry?$code:($temporary?'RETRIES_EXHAUSTED':$code),'delay'=>$delay,'id'=>$id,'token'=>$token]);
  if($q->rowCount()!==1)throw new \RuntimeException('JOB_LEASE_LOST');
  if($pilot)$db->commit();
  }catch(\Throwable $e){if($pilot&&$db->inTransaction())$db->rollBack();throw $e;}finally{if($pilot)\AIVisiory\Services\ProjectQueueLimits::release($db,$gate);}
 }
}
