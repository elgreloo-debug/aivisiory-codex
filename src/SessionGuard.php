<?php
declare(strict_types=1);
namespace AIVisiory\Security;
require_once __DIR__.'/Db.php';
final class SessionGuard {
 public static function validate(array $session,int $now,int $idle=1800,int $absolute=28800):array {
  $id=Security::requireIdentity($session);
  $issued=$session['authenticated_at']??null;$seen=$session['last_seen_at']??null;
  if(!is_int($issued)||!is_int($seen)||$issued>$now||$seen>$now||$seen<$issued||$now-$issued>$absolute||$now-$seen>$idle)throw new \RuntimeException('SESSION_EXPIRED');
  return $id;
 }
 public static function touch():void {if(session_status()!==PHP_SESSION_ACTIVE)throw new \RuntimeException('SESSION_REQUIRED');$identity=self::validate($_SESSION,time());
  if(!is_int($_SESSION['credentials_version']??null))throw new \RuntimeException('SESSION_EXPIRED');
  $db=\AIVisiory\Infrastructure\Db::connect();$q=$db->prepare('SELECT u.credentials_version FROM users u JOIN tenant_memberships tm ON tm.user_id=u.id WHERE u.id=? AND tm.tenant_id=? AND tm.revoked_at IS NULL AND u.deleted_at IS NULL');$q->execute([$identity['user_id'],$identity['tenant_id']]);$version=$q->fetchColumn();
  if($version===false||(int)$version!==$_SESSION['credentials_version'])throw new \RuntimeException('SESSION_EXPIRED');
  $_SESSION['last_seen_at']=time();}
}
