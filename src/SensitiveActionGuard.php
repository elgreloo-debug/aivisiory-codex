<?php
declare(strict_types=1);
namespace AIVisiory\Security;
require_once __DIR__.'/LoginGuard.php';
/** Per-user and per-IP throttling for password-confirmed account security actions.
 * Separate action namespace prevents mixing with ordinary login attempts.
 * Secret must be stable across all application instances and >=32 bytes.
 */
final class SensitiveActionGuard {
 public static function digests(int $tenant,int $user,string $action,string $ip,string $secret):array {
  if($tenant<1||$user<1||!in_array($action,['google_link','google_unlink'],true))throw new \RuntimeException('INVALID_ACTION');
  if(strlen($secret)<32)throw new \RuntimeException('RATE_LIMIT_SECRET_REQUIRED');
  $subject=hash_hmac('sha256',"security\0".$action."\0".$tenant."\0".$user,$secret,true);
  $network=hash_hmac('sha256',"security_ip\0".$action."\0".$tenant."\0".$user."\0".$ip,$secret,true);
  return [$subject,$network];
 }
 public static function check(\PDO $db,array $digests):void {
  foreach($digests as $digest)LoginGuard::check($db,$digest,5,900);
 }
 public static function record(\PDO $db,array $digests,bool $success):void {
  foreach($digests as $digest)LoginGuard::record($db,$digest,$success);
 }
}
