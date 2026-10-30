<?php
declare(strict_types=1);
namespace AIVisiory\Account;
require_once __DIR__.'/../Auth.php';
require_once __DIR__.'/MailOutbox.php';
use AIVisiory\Auth\Auth;
/** Local account lifecycle. No external identity/email API or payment is invoked. */
final class AccountLifecycle {
 public static function throttle(\PDO $db,string $action,string $ip):void {
  $secret=(string)(getenv('AIVISIORY_RATE_SECRET')?:'');
  if(strlen($secret)<32)throw new \RuntimeException('RATE_LIMIT_SECRET_REQUIRED');
  $scope=hash_hmac('sha256',$action."\0".$ip,$secret);$window=intdiv(time(),900)*900;
  $db->beginTransaction();
  try {
   $q=$db->prepare('INSERT INTO account_action_limits(scope_hash,window_start,attempts) VALUES(?,?,0) ON DUPLICATE KEY UPDATE attempts=attempts');$q->execute([$scope,$window]);
   $q=$db->prepare('SELECT attempts FROM account_action_limits WHERE scope_hash=? AND window_start=? FOR UPDATE');$q->execute([$scope,$window]);
   if((int)$q->fetchColumn()>=($action==='token'?20:5))throw new \RuntimeException('ACCOUNT_RATE_LIMIT');
   $db->prepare('UPDATE account_action_limits SET attempts=attempts+1 WHERE scope_hash=? AND window_start=?')->execute([$scope,$window]);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function register(\PDO $db,string $email,string $password,string $locale):void {
  $email=Auth::validEmail($email);$hash=Auth::passwordHash($password);MailOutbox::assertConfigured();
  $db->beginTransaction();
  try {
   $q=$db->prepare('SELECT id FROM users WHERE email=? FOR UPDATE');$q->execute([$email]);
   if($q->fetchColumn()){$db->commit();return;}
   $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Personal workspace']);$tenant=(int)$db->lastInsertId();
   $db->prepare('INSERT INTO users(email,password_hash,email_verification_required) VALUES(?,?,1)')->execute([$email,$hash]);$user=(int)$db->lastInsertId();
   $db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$tenant,$user,'owner']);
   $db->prepare('INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,?,0)')->execute([$user,'USD']);
   self::issue($db,$user,$email,'verify',$locale);$db->commit();
  }catch(\PDOException $e){
   if($db->inTransaction())$db->rollBack();
   // A simultaneous signup with this email must not create an orphan workspace.
   if(($e->errorInfo[1]??null)===1062)return;
   throw $e;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function request(\PDO $db,string $email,string $purpose,string $locale):void {
  if(!in_array($purpose,['verify','reset'],true))throw new \InvalidArgumentException('INVALID_PURPOSE');
  $email=Auth::validEmail($email);MailOutbox::assertConfigured();$db->beginTransaction();
  try {
   $q=$db->prepare('SELECT id,email_verification_required,email_verified_at FROM users WHERE email=? FOR UPDATE');$q->execute([$email]);$u=$q->fetch(\PDO::FETCH_ASSOC);
   if($u){
    $q=$db->prepare('SELECT 1 FROM tenant_memberships WHERE user_id=? AND revoked_at IS NULL LIMIT 1');$q->execute([$u['id']]);$active=(bool)$q->fetchColumn();
    $pending=(bool)$u['email_verification_required']&&$u['email_verified_at']===null;
    if($active&&(($purpose==='verify'&&$pending)||($purpose==='reset'&&!$pending)))self::issue($db,(int)$u['id'],$email,$purpose,$locale);
   }
   $db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 private static function issue(\PDO $db,int $user,string $email,string $purpose,string $locale):void {
  // User row is already locked: bound per-address mail volume across different IPs.
  $q=$db->prepare('SELECT COUNT(*) FROM account_tokens WHERE user_id=? AND purpose=? AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)');$q->execute([$user,$purpose]);
  if((int)$q->fetchColumn()>=5)return;
  $token=bin2hex(random_bytes(32));
  $db->prepare('UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP() WHERE user_id=? AND purpose=? AND consumed_at IS NULL')->execute([$user,$purpose]);
  $seconds=$purpose==='verify'?86400:3600;
  $q=$db->prepare('INSERT INTO account_tokens(user_id,purpose,token_hash,expires_at,created_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL '.$seconds.' SECOND),UTC_TIMESTAMP())');$q->execute([$user,$purpose,hash('sha256',$token,true)]);
  MailOutbox::queue($db,$user,$email,$purpose,$token,$locale);
 }
 public static function consume(\PDO $db,string $purpose,string $token,?string $password=null):void {
  if(!in_array($purpose,['verify','reset'],true)||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new \InvalidArgumentException('INVALID_ACCOUNT_TOKEN');
  $hash=$purpose==='reset'?Auth::passwordHash($password??''):null;
  $db->beginTransaction();
  try {
   // Read owner first, then always lock user before token: issuance has the same order.
   $q=$db->prepare('SELECT user_id FROM account_tokens WHERE token_hash=? AND purpose=?');$q->execute([hash('sha256',$token,true),$purpose]);$user=(int)$q->fetchColumn();
   if(!$user)throw new \InvalidArgumentException('INVALID_ACCOUNT_TOKEN');
   $q=$db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$q->execute([$user]);if(!$q->fetchColumn())throw new \InvalidArgumentException('INVALID_ACCOUNT_TOKEN');
   $q=$db->prepare('SELECT id FROM account_tokens WHERE user_id=? AND token_hash=? AND purpose=? AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE');$q->execute([$user,hash('sha256',$token,true),$purpose]);$id=(int)$q->fetchColumn();
   if(!$id)throw new \InvalidArgumentException('INVALID_ACCOUNT_TOKEN');
   $q=$db->prepare('SELECT 1 FROM tenant_memberships WHERE user_id=? AND revoked_at IS NULL LIMIT 1');$q->execute([$user]);if(!$q->fetchColumn())throw new \InvalidArgumentException('INVALID_ACCOUNT_TOKEN');
   if($purpose==='verify')$db->prepare('UPDATE users SET email_verified_at=UTC_TIMESTAMP(),email_verification_required=0 WHERE id=?')->execute([$user]);
   else $db->prepare('UPDATE users SET password_hash=?,credentials_version=credentials_version+1 WHERE id=?')->execute([$hash,$user]);
   $db->prepare('UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP() WHERE user_id=? AND purpose=? AND consumed_at IS NULL')->execute([$user,$purpose]);
   $db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
