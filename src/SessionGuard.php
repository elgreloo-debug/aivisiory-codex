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
 public static function pageFailure(\Throwable $error,mixed $locale):never {
  if(Security::errorCode($error)===401){
   // Forward only a supported language. Keep project IDs and return paths private.
   $lang=match($locale){'ru'=>'ru','uk','ua'=>'uk','en'=>'en',default=>null};
   header('Location: /aivisiory/login'.($lang===null?'':'?lang='.$lang),true,303);
   exit;
  }
  http_response_code(503);
  echo match($locale){
   'ru'=>'Сервис временно недоступен. Повторите попытку позже.',
   'uk','ua'=>'Сервіс тимчасово недоступний. Спробуйте ще раз пізніше.',
   default=>'Service temporarily unavailable. Please try again later.'
  };
  exit;
 }
 public static function touch():void {self::touchAndConnect();}
 /** Reuse this request's validated connection only. Never cache it across requests. */
 public static function touchAndConnect():\PDO {
  if(session_status()!==PHP_SESSION_ACTIVE)throw new \RuntimeException('SESSION_REQUIRED');$identity=self::validate($_SESSION,time());
  if(!is_int($_SESSION['credentials_version']??null))throw new \RuntimeException('SESSION_EXPIRED');
  $db=\AIVisiory\Infrastructure\Db::connect();$q=$db->prepare('SELECT u.credentials_version FROM users u JOIN tenant_memberships tm ON tm.user_id=u.id WHERE u.id=? AND tm.tenant_id=? AND tm.revoked_at IS NULL AND u.deleted_at IS NULL');$q->execute([$identity['user_id'],$identity['tenant_id']]);$version=$q->fetchColumn();
  if($version===false||(int)$version!==$_SESSION['credentials_version'])throw new \RuntimeException('SESSION_EXPIRED');
  $_SESSION['last_seen_at']=time();
  return $db;
 }
}
