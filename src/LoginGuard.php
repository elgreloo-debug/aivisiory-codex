<?php
declare(strict_types=1);
namespace AIVisiory\Security;
/** Database-backed, fail-closed throttle. Requires 002_security_controls.sql. */
final class LoginGuard {
 /** Serialize check, password verification and recording across real DB connections. */
 public static function attempt(\PDO $db,string $digest,callable $authenticate):array {
  $name='aiv:'.substr(hash('sha256',$digest),0,60);
  $lock=$db->prepare('SELECT GET_LOCK(?,2)');$lock->execute([$name]);
  if((int)$lock->fetchColumn()!==1)throw new \RuntimeException('TOO_MANY_ATTEMPTS');
  try {
   self::check($db,$digest);
   try {$identity=$authenticate();}
   catch(\Throwable $e){self::record($db,$digest,false);throw $e;}
   self::record($db,$digest,true);
   return $identity;
  } finally {
   $release=$db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$name]);
  }
 }
 public static function digest(string $email,int $tenant,string $ip,string $secret):string {
  if(strlen($secret)<32)throw new \RuntimeException('RATE_LIMIT_SECRET_REQUIRED');
  return hash_hmac('sha256',strtolower(trim($email))."\0".$tenant."\0".$ip,$secret,true);
 }
 public static function check(\PDO $db,string $digest,int $max=5,int $window=900):void {
  $q=$db->prepare('SELECT COUNT(*) FROM login_attempts WHERE identity_digest=:digest AND attempted_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL '.(int)$window.' SECOND) AND succeeded=0');
  $q->bindValue(':digest',$digest,\PDO::PARAM_LOB);$q->execute();
  if((int)$q->fetchColumn()>=$max)throw new \RuntimeException('TOO_MANY_ATTEMPTS');
 }
 public static function record(\PDO $db,string $digest,bool $success):void {
  $q=$db->prepare('INSERT INTO login_attempts(identity_digest,attempted_at,succeeded) VALUES (:digest,UTC_TIMESTAMP(),:success)');
  $q->bindValue(':digest',$digest,\PDO::PARAM_LOB);$q->bindValue(':success',$success?1:0,\PDO::PARAM_INT);$q->execute();
 }
}
