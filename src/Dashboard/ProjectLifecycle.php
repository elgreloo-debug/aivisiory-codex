<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
require_once __DIR__.'/../Security.php';require_once __DIR__.'/ProjectRepository.php';
use AIVisiory\Security\Security;

/** Reversible archive; physical deletion needs a separately approved retention policy. */
final class ProjectLifecycle {
 private static function manage(\PDO $db,int $tenant,int $user,int $project,bool $archive):void {
  if(min($tenant,$user,$project)<1)throw new \RuntimeException('FORBIDDEN');
  if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');
  $db->beginTransaction();
  try{
   Security::lockProjectAccess($db,$tenant,$user,$project);
   $role=ProjectRepository::membershipRole($db,$tenant,$user);
   if(!in_array($role,['owner','admin'],true))throw new \RuntimeException('FORBIDDEN');
   $sql=$archive?'UPDATE projects SET archived_at=COALESCE(archived_at,UTC_TIMESTAMP()),archived_by_user_id=COALESCE(archived_by_user_id,?) WHERE id=? AND tenant_id=?':'UPDATE projects SET archived_at=NULL,archived_by_user_id=NULL WHERE id=? AND tenant_id=? AND archived_at IS NOT NULL';
   $q=$db->prepare($sql);$q->execute($archive?[$user,$project,$tenant]:[$project,$tenant]);if($q->rowCount()!==1)throw new \RuntimeException('PROJECT_NOT_FOUND');$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function archive(\PDO $db,int $tenant,int $user,int $project):void {
  self::manage($db,$tenant,$user,$project,true);
 }
 public static function restore(\PDO $db,int $tenant,int $user,int $project):void {self::manage($db,$tenant,$user,$project,false);}
}
