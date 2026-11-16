<?php
declare(strict_types=1);
namespace AIVisiory\Account;
require_once __DIR__.'/../Security.php';
use AIVisiory\Security\Security;
/** Destroy only the calling pure-CSRF anonymous session,never an authenticated/user-data session. */
final class AnonymousSessionCleanup {
 public static function discard(mixed $csrf):void {
  if(session_status()!==PHP_SESSION_ACTIVE)throw new \RuntimeException('SESSION_REQUIRED');
  if(array_diff(array_keys($_SESSION),['csrf']))throw new \RuntimeException('ANONYMOUS_SESSION_REQUIRED');
  Security::requireCsrf($csrf);
  if(!@session_destroy())throw new \RuntimeException('ANONYMOUS_SESSION_CLEANUP_FAILED');
  $_SESSION=[];
 }
}
