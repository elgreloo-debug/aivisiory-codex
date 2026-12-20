<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/AccountScope.php';
require_once __DIR__.'/Policy.php';require_once __DIR__.'/LegalHold.php';require_once __DIR__.'/../Auth.php';require_once __DIR__.'/../Account/AccountLifecycle.php';
use AIVisiory\Auth\Auth;
/** Account access erasure. Shared business/financial records are disclosed and retained. */
final class AccountErasure {
 private static function user(\PDO $db,int $user):array {$q=$db->prepare('SELECT id,email,password_hash,deleted_at,credentials_version FROM users WHERE id=? FOR UPDATE');$q->execute([$user]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row||$row['deleted_at']!==null)throw new \RuntimeException('UNAUTHENTICATED');return $row;}
 private static function lockAccess(\PDO $db,int $user):void {
  foreach(['tenant_memberships'=>'tenant_id','project_memberships'=>'project_id'] as $table=>$order){$q=$db->prepare('SELECT '.$order.' FROM '.$table.' WHERE user_id=? ORDER BY '.$order.' FOR UPDATE');$q->execute([$user]);$q->fetchAll(\PDO::FETCH_COLUMN);}
 }
 private static function count(\PDO $db,string $sql,array $args):int{$q=$db->prepare($sql);$q->execute($args);return (int)$q->fetchColumn();}
 private static function plan(\PDO $db,int $user,array $row):array {
  $holds=LegalHold::activeForAccount($db,$user);$owned=self::count($db,"SELECT COUNT(*) FROM projects p JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL AND tm.role='owner' AND NOT EXISTS(SELECT 1 FROM tenant_memberships co WHERE co.tenant_id=tm.tenant_id AND co.user_id<>tm.user_id AND co.role='owner' AND co.revoked_at IS NULL)",[$user]);
  $lastShared=self::count($db,"SELECT COUNT(*) FROM tenant_memberships me WHERE me.user_id=? AND me.revoked_at IS NULL AND me.role='owner' AND EXISTS(SELECT 1 FROM tenant_memberships other WHERE other.tenant_id=me.tenant_id AND other.user_id<>me.user_id AND other.revoked_at IS NULL) AND NOT EXISTS(SELECT 1 FROM tenant_memberships co WHERE co.tenant_id=me.tenant_id AND co.user_id<>me.user_id AND co.role='owner' AND co.revoked_at IS NULL)",[$user]);
  $active=self::count($db,"SELECT COUNT(*) FROM offline_analysis_jobs WHERE user_id=? AND status NOT IN ('SUCCEEDED','FAILED','REJECTED')",[$user])+self::count($db,"SELECT COUNT(*) FROM seo_jobs WHERE user_id=? AND status IN ('queued','running')",[$user])+self::count($db,"SELECT COUNT(*) FROM network_analysis_runs WHERE user_id=? AND state='CAPTURING'",[$user]);
  $q=$db->prepare('SELECT id,available_cents,reserved_cents FROM wallet_accounts WHERE user_id=? ORDER BY id FOR UPDATE');$q->execute([$user]);$wallets=$q->fetchAll(\PDO::FETCH_ASSOC);$balance=0;foreach($wallets as $w)if((int)$w['available_cents']!==0||(int)$w['reserved_cents']!==0)$balance++;
  $pending=self::count($db,"SELECT COUNT(*) FROM wallet_topups t JOIN wallet_accounts w ON w.id=t.wallet_id WHERE w.user_id=? AND t.state='PENDING'",[$user])+self::count($db,"SELECT COUNT(*) FROM billable_operations o JOIN wallet_accounts w ON w.id=o.wallet_id WHERE w.user_id=? AND o.state NOT IN ('CHARGED','REFUNDED','CANCELLED','FAILED')",[$user]);
  $active+=self::count($db,"SELECT COUNT(*) FROM groq_execution_jobs WHERE user_id=? AND state IN ('QUOTED','QUEUED','RUNNING','REVIEW_REQUIRED')",[$user]);
  $active+=self::count($db,"SELECT COUNT(*) FROM large_datasets WHERE user_id=? AND state='OPEN'",[$user]);
  $active+=self::count($db,"SELECT COUNT(*) FROM service_import_sessions WHERE user_id=? AND state='OPEN'",[$user]);
  $monitoring=self::count($db,'SELECT COUNT(*) FROM service_monitor_rules WHERE user_id=? AND is_active=1',[$user]);
  $unknown=array_merge(AccountScope::unknown($db),DeletionEdges::unknown($db,AccountScope::ERASE,false));
  $blocked=[];if($unknown)$blocked[]='SCHEMA_NOT_REVIEWED';if($holds)$blocked[]='LEGAL_HOLD';if($owned)$blocked[]='OWNED_PROJECTS';if($lastShared)$blocked[]='TRANSFER_OWNERSHIP';if($active)$blocked[]='ACTIVE_WORK';if($monitoring)$blocked[]='ACTIVE_MONITORING';if($balance||$pending)$blocked[]='UNSETTLED_WALLET';if(!is_string($row['password_hash'])||$row['password_hash']==='')$blocked[]='PASSWORD_REAUTH_REQUIRED';
  $counts=[];foreach(AccountScope::ERASE as $table)$counts[$table]=self::count($db,'SELECT COUNT(*) FROM '.Policy::identifier($table).' WHERE user_id=?',[$user]);$counts['memberships_to_revoke']=self::count($db,'SELECT COUNT(*) FROM tenant_memberships WHERE user_id=? AND revoked_at IS NULL',[$user]);
  $counts['project_memberships']=self::count($db,'SELECT COUNT(*) FROM project_memberships WHERE user_id=? AND revoked_at IS NULL',[$user]);
  $registry=$db->prepare('SELECT is_active,can_propose,can_review FROM ai_registry_admin_permissions WHERE user_id=? FOR UPDATE');
  $registry->execute([$user]);
  $grant=$registry->fetch(\PDO::FETCH_ASSOC);
  $counts['registry_access_to_revoke']=$grant && array_filter($grant)?1:0;
  $plan=['unreviewed_account_fields'=>$unknown,'policy_version'=>Policy::load()['version'],'user_id'=>$user,'credentials_version'=>(int)$row['credentials_version'],'delete_counts'=>$counts,'owned_projects'=>$owned,'last_shared_owner'=>$lastShared,'active_work'=>$active,'active_monitoring'=>$monitoring,'wallets_requiring_settlement'=>$balance,'pending_financial_operations'=>$pending,'hold_ids'=>array_map(static fn($h)=>(int)$h['id'],$holds),'blocked'=>$blocked,'retained_categories'=>['PSEUDONYMIZED_USER_ID','PRIVATE_PROJECT_REPORTS','SHARED_WORKSPACE_CONTENT','SUPPORT_RECORDS','FINANCIAL_RECORDS','SECURITY_AND_DELETION_AUDIT']];$plan['sha256']=Policy::hash($plan+['registry_access'=>$grant?:null]);return $plan;
 }
 public static function preview(\PDO $db,int $user):array {
  if($user<1||$db->inTransaction())throw new \InvalidArgumentException('INVALID_ACCOUNT');$db->beginTransaction();try{Policy::lock($db);$row=self::user($db,$user);self::lockAccess($db,$user);$plan=self::plan($db,$user,$row);$plan['confirmation_email']=$row['email'];$db->commit();return $plan;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function close(\PDO $db,int $user,string $email,#[\SensitiveParameter] string $password,string $expectedHash,string $key):array {
  Policy::requestKey($key);if($user<1||strlen($password)>1024||!preg_match('/^[a-f0-9]{64}$/D',$expectedHash)||$db->inTransaction())throw new \InvalidArgumentException('INVALID_ACCOUNT_REQUEST');\AIVisiory\Account\AccountLifecycle::throttle($db,'erase-account:'.$user,'account');$db->beginTransaction();
  try{Policy::lock($db);$row=self::user($db,$user);self::lockAccess($db,$user);if(!hash_equals($row['email'],$email)||!Auth::verify($password,$row['password_hash']))throw new \RuntimeException('REAUTHENTICATION_FAILED');$plan=self::plan($db,$user,$row);if(!hash_equals($plan['sha256'],$expectedHash))throw new \DomainException('DELETION_PLAN_CHANGED');if($plan['blocked'])throw new \DomainException('DELETION_BLOCKED');
   foreach(AccountScope::ERASE as $table)$db->prepare('DELETE FROM '.Policy::identifier($table).' WHERE user_id=?')->execute([$user]);
   if($plan['delete_counts']['registry_access_to_revoke']){
    $revoke=$db->prepare('UPDATE ai_registry_admin_permissions SET is_active=0,can_propose=0,can_review=0 WHERE user_id=?');
    $revoke->execute([$user]);
    if($revoke->rowCount()!==1)throw new \RuntimeException('REGISTRY_REVOKE_CONFLICT');
   }
   $db->prepare('UPDATE project_memberships SET revoked_at=COALESCE(revoked_at,UTC_TIMESTAMP()) WHERE user_id=?')->execute([$user]);$db->prepare('UPDATE tenant_memberships SET revoked_at=COALESCE(revoked_at,UTC_TIMESTAMP()) WHERE user_id=?')->execute([$user]);
   $db->prepare('UPDATE users SET email=?,password_hash=NULL,email_verified_at=NULL,email_verification_required=0,credentials_version=credentials_version+1,deleted_at=UTC_TIMESTAMP() WHERE id=? AND deleted_at IS NULL')->execute(['deleted-'.$user.'-'.bin2hex(random_bytes(12)).'@account.invalid',$user]);
   $result=['user_id'=>$user,'closed'=>true,'deleted_counts'=>$plan['delete_counts'],'retained_categories'=>$plan['retained_categories'],'remote_token_revocation_performed'=>false];$result['audit_event_id']=Policy::audit($db,null,'ACCOUNT',$user,$user,null,'ACCOUNT_CLOSED',$key,$expectedHash,$result);$db->commit();return $result;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
