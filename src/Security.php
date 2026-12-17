<?php
declare(strict_types=1);
namespace AIVisiory\Security;
final class Security {
 public static function headers(): void {
  foreach (["X-Content-Type-Options: nosniff", "Referrer-Policy: strict-origin-when-cross-origin", "X-Frame-Options: DENY", "Permissions-Policy: camera=(), microphone=(), geolocation=()", "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'"] as $h) header($h);
 }
 public static function requireJsonContentType(mixed $value): void {
  if (!is_string($value) || !preg_match('~^\s*application/json\s*(?:;\s*charset\s*=\s*(?:utf-8|"utf-8")\s*)?$~iD', $value)) {
   throw new \InvalidArgumentException('UNSUPPORTED_CONTENT_TYPE');
  }
 }
 public static function sessionOptions(bool $https): array {
  $options=['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_httponly'=>1,'cookie_secure'=>$https,'cookie_samesite'=>'Lax'];
  // PHP 8.4 deprecates changing the ID format. A warning here can corrupt JSON before headers.
  if(PHP_VERSION_ID<80400)$options+=['sid_length'=>48,'sid_bits_per_character'=>6];
  return $options;
 }
 public static function csrfToken(): string {if(session_status()!==PHP_SESSION_ACTIVE)throw new \RuntimeException('SESSION_REQUIRED');if(!isset($_SESSION['csrf'])||!is_string($_SESSION['csrf'])||preg_match('/^[a-f0-9]{64}$/D',$_SESSION['csrf'])!==1)$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
 public static function requireCsrf(mixed $submitted):void {if(!is_string($submitted)||!preg_match('/^[a-f0-9]{64}$/D',$submitted)||!hash_equals(self::csrfToken(),$submitted))throw new \RuntimeException('CSRF_INVALID');}
 public static function requireIdentity(array $session): array {if(!isset($session['user_id'],$session['tenant_id'])||!is_int($session['user_id'])||$session['user_id']<1||!is_int($session['tenant_id'])||$session['tenant_id']<1)throw new \RuntimeException('UNAUTHENTICATED');return ['user_id'=>$session['user_id'],'tenant_id'=>$session['tenant_id']];}
 public static function projectAccess(\PDO $db,int $tenant,int $user,int $project):bool {if(min($tenant,$user,$project)<1)return false;$q=$db->prepare('SELECT 1 FROM project_memberships pm INNER JOIN projects p ON p.id=pm.project_id AND p.tenant_id=pm.tenant_id INNER JOIN tenant_memberships tm ON tm.tenant_id=pm.tenant_id AND tm.user_id=pm.user_id WHERE pm.tenant_id=:t AND pm.user_id=:u AND pm.project_id=:p AND pm.revoked_at IS NULL AND tm.revoked_at IS NULL LIMIT 1');$q->execute(['t'=>$tenant,'u'=>$user,'p'=>$project]);return (bool)$q->fetchColumn();}
 public static function lockProjectAccess(\PDO $db,int $tenant,int $user,int $project,bool $activeOnly=false):void {
  if(!$db->inTransaction())throw new \LogicException('TRANSACTION_REQUIRED');
  if(min($tenant,$user,$project)<1)throw new \RuntimeException('FORBIDDEN');
  // Lock both membership rows in a stable order so revocation cannot commit
  // between the permission check and a protected Google write.
  $tm=$db->prepare('SELECT revoked_at FROM tenant_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE');
  $tm->execute([$tenant,$user]);$tenantRow=$tm->fetch(\PDO::FETCH_ASSOC);
  if(!$tenantRow||$tenantRow['revoked_at']!==null)throw new \RuntimeException('FORBIDDEN');
  // Fetch the locked project in the same current read. Pre-049 schemas have no archive state.
  $pm=$db->prepare('SELECT p.*,pm.revoked_at AS membership_revoked_at FROM project_memberships pm JOIN projects p ON p.id=pm.project_id AND p.tenant_id=pm.tenant_id WHERE pm.tenant_id=? AND pm.project_id=? AND pm.user_id=? FOR UPDATE');
  $pm->execute([$tenant,$project,$user]);$projectRow=$pm->fetch(\PDO::FETCH_ASSOC);
  if(!$projectRow||$projectRow['membership_revoked_at']!==null||($activeOnly&&isset($projectRow['archived_at'])))throw new \RuntimeException('FORBIDDEN');
 }
 public static function urlAccess(\PDO $db,int $tenant,int $project,int $url):bool {if(min($tenant,$project,$url)<1)return false;$q=$db->prepare('SELECT 1 FROM project_urls WHERE tenant_id=:t AND project_id=:p AND id=:u LIMIT 1');$q->execute(['t'=>$tenant,'p'=>$project,'u'=>$url]);return (bool)$q->fetchColumn();}
 public static function errorCode(\Throwable $e):int {return match($e->getMessage()){'UNAUTHENTICATED'=>401,'SESSION_EXPIRED'=>401,'FORBIDDEN'=>403,'CSRF_INVALID'=>403,default=>500};}
}
