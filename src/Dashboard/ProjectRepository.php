<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
final class ProjectRepository {
 public static function listForUser(\PDO $db,int $tenant,int $user,int $limit=20,int $offset=0):array {
  if($tenant<1||$user<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $limit=max(1,min(50,$limit));$offset=max(0,$offset);
  $sql='SELECT p.id,p.hostname,p.created_at FROM projects p INNER JOIN project_memberships pm ON pm.project_id=p.id AND pm.tenant_id=p.tenant_id AND pm.user_id=:u AND pm.revoked_at IS NULL INNER JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=:u2 AND tm.revoked_at IS NULL WHERE p.tenant_id=:t AND p.archived_at IS NULL ORDER BY p.id DESC LIMIT '.$limit.' OFFSET '.$offset;
  $q=$db->prepare($sql);$q->execute(['u'=>$user,'u2'=>$user,'t'=>$tenant]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 public static function membershipRole(\PDO $db,int $tenant,int $user):?string {
  $q=$db->prepare('SELECT role FROM tenant_memberships WHERE tenant_id=:t AND user_id=:u AND revoked_at IS NULL LIMIT 1');$q->execute(['t'=>$tenant,'u'=>$user]);$role=$q->fetchColumn();return is_string($role)?$role:null;
 }
 public static function listArchivedForManager(\PDO $db,int $tenant,int $user,int $limit=50):array {
  if($tenant<1||$user<1)throw new \InvalidArgumentException('INVALID_SCOPE');$role=self::membershipRole($db,$tenant,$user);if(!in_array($role,['owner','admin'],true))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT id,hostname,created_at,archived_at,archived_by_user_id FROM projects WHERE tenant_id=? AND archived_at IS NOT NULL ORDER BY archived_at DESC,id DESC LIMIT '.max(1,min(50,$limit)));$q->execute([$tenant]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
}
