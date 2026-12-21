<?php
declare(strict_types=1);
namespace AIVisiory\Google;
final class GoogleSignInRepository {
 public static function resolve(\PDO $db,string $sub,string $email):array {
  $db->beginTransaction();
  try {
   $q=$db->prepare('SELECT u.id,u.email,u.credentials_version FROM google_login_identities gi JOIN users u ON u.id=gi.user_id WHERE gi.google_sub=:sub FOR UPDATE');$q->execute(['sub'=>$sub]);$existing=$q->fetch(\PDO::FETCH_ASSOC);
   if($existing){
    if(strtolower((string)$existing['email'])!==$email)throw new \RuntimeException('GOOGLE_EMAIL_CHANGED_REVIEW_REQUIRED');
    $user=(int)$existing['id'];$q=$db->prepare('SELECT tenant_id FROM tenant_memberships WHERE user_id=:u AND revoked_at IS NULL ORDER BY tenant_id LIMIT 1');$q->execute(['u'=>$user]);$tenant=(int)$q->fetchColumn();if(!$tenant)throw new \RuntimeException('ACCOUNT_DISABLED');$type='login';
   }else{
    // Do not silently attach Google identity to an existing password account by email.
    $q=$db->prepare('SELECT id FROM users WHERE email=:email LIMIT 1');$q->execute(['email'=>$email]);if($q->fetchColumn())throw new \RuntimeException('EXISTING_EMAIL_LINK_REQUIRED');
    $q=$db->prepare('INSERT INTO tenants(name) VALUES (:name)');$q->execute(['name'=>'Personal workspace']);$tenant=(int)$db->lastInsertId();
    $q=$db->prepare('INSERT INTO users(email,password_hash,email_verified_at,email_verification_required) VALUES (:email,NULL,UTC_TIMESTAMP(),0)');$q->execute(['email'=>$email]);$user=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',0)")->execute([$user]);
    $q=$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES (:t,:u,:r)');$q->execute(['t'=>$tenant,'u'=>$user,'r'=>'owner']);
    $q=$db->prepare('INSERT INTO google_login_identities(google_sub,user_id) VALUES (:sub,:u)');$q->execute(['sub'=>$sub,'u'=>$user]);$type='registered';
   }
   $q=$db->prepare('INSERT INTO login_events(user_id,tenant_id,method,event_type) VALUES (:u,:t,:method,:type)');$q->execute(['u'=>$user,'t'=>$tenant,'method'=>'google','type'=>$type]);
   $db->commit();return ['user_id'=>$user,'tenant_id'=>$tenant,'credentials_version'=>(int)($existing['credentials_version']??1)];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function unlink(\PDO $db,int $tenant,int $user):void {
  if($tenant<1||$user<1)throw new \RuntimeException('FORBIDDEN');
  $db->beginTransaction();
  try{
   // Lock the user row so a concurrent password change or account operation cannot race unlink.
   $q=$db->prepare('SELECT u.password_hash FROM users u JOIN tenant_memberships tm ON tm.user_id=u.id WHERE u.id=:u AND tm.tenant_id=:t AND tm.revoked_at IS NULL FOR UPDATE');
   $q->execute(['u'=>$user,'t'=>$tenant]);$hash=$q->fetchColumn();
   if(!is_string($hash)||$hash==='')throw new \RuntimeException('PASSWORD_REQUIRED_BEFORE_UNLINK');
   $q=$db->prepare('DELETE FROM google_login_identities WHERE user_id=:u');$q->execute(['u'=>$user]);
   if($q->rowCount()!==1)throw new \RuntimeException('GOOGLE_NOT_LINKED');
   $q=$db->prepare("INSERT INTO login_events(user_id,tenant_id,method,event_type) VALUES (:u,:t,'google','unlinked')");$q->execute(['u'=>$user,'t'=>$tenant]);
   $db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function link(\PDO $db,int $tenant,int $user,string $sub,string $email):void {
  if($tenant<1||$user<1)throw new \RuntimeException('FORBIDDEN');
  $db->beginTransaction();
  try{
   $q=$db->prepare('SELECT u.email FROM users u JOIN tenant_memberships tm ON tm.user_id=u.id WHERE u.id=:u AND tm.tenant_id=:t AND tm.revoked_at IS NULL FOR UPDATE');
   $q->execute(['u'=>$user,'t'=>$tenant]);$row=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$row||strtolower((string)$row['email'])!==$email)throw new \RuntimeException('GOOGLE_EMAIL_MISMATCH');
   $q=$db->prepare('SELECT user_id FROM google_login_identities WHERE google_sub=:sub FOR UPDATE');$q->execute(['sub'=>$sub]);
   if($q->fetchColumn())throw new \RuntimeException('GOOGLE_IDENTITY_ALREADY_LINKED');
   $q=$db->prepare('SELECT google_sub FROM google_login_identities WHERE user_id=:u FOR UPDATE');$q->execute(['u'=>$user]);
   if($q->fetchColumn())throw new \RuntimeException('ACCOUNT_ALREADY_LINKED');
   $q=$db->prepare('INSERT INTO google_login_identities(google_sub,user_id) VALUES (:sub,:u)');$q->execute(['sub'=>$sub,'u'=>$user]);
   $q=$db->prepare('INSERT INTO login_events(user_id,tenant_id,method,event_type) VALUES (:u,:t,\'google\',\'linked\')');$q->execute(['u'=>$user,'t'=>$tenant]);
   $db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
