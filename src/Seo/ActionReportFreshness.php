<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Reject progress writes originating from an outdated stored check. */
final class ActionReportFreshness {
 public static function requireLatest(int $requestedCheckId,int $latestCheckId):void {
  if($requestedCheckId<1||$latestCheckId<1)throw new \InvalidArgumentException('INVALID_CHECK_ID');
  if($requestedCheckId!==$latestCheckId)throw new \DomainException('STALE_REPORT');
 }
 public static function latestCheckId(\PDO $db,int $tenant,int $project,int $url):?int {
  if(min($tenant,$project,$url)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $q=$db->prepare('SELECT id FROM seo_page_checks WHERE tenant_id=:t AND project_id=:p AND url_id=:u ORDER BY id DESC LIMIT 1');
  $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$url]);
  $id=$q->fetchColumn();
  return $id===false?null:(int)$id;
 }
}
