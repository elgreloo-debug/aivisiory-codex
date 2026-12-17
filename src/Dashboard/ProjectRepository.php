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
 /** Resolve a deep link within the caller's active projects, including later pages. */
 public static function dashboardPage(\PDO $db,int $tenant,int $user,int $requested,int $page):array {
  if(min($tenant,$user,$page)<1||$requested<0)throw new \InvalidArgumentException('INVALID_SCOPE');
  $scope=' FROM projects p
   JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id AND pm.user_id=? AND pm.revoked_at IS NULL
   JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=pm.user_id AND tm.revoked_at IS NULL
   WHERE p.tenant_id=? AND p.archived_at IS NULL';
  $q=$db->prepare('SELECT COUNT(*) AS total,COUNT(CASE WHEN p.id>? THEN 1 END) AS newer'.$scope);
  $q->execute([$requested,$user,$tenant]);
  $counts=$q->fetch(\PDO::FETCH_ASSOC);
  $total=(int)$counts['total'];
  $pages=max(1,(int)ceil($total/20));
  $page=$requested?intdiv((int)$counts['newer'],20)+1:min($page,$pages);
  $q=$db->prepare('SELECT p.id,p.hostname,p.created_at,
   (SELECT COUNT(*) FROM seo_page_checks c WHERE c.tenant_id=p.tenant_id AND c.project_id=p.id) AS analysis_count,
   (SELECT COUNT(*) FROM project_urls pu WHERE pu.tenant_id=p.tenant_id AND pu.project_id=p.id) AS url_count
   '.$scope.' ORDER BY p.id DESC LIMIT 20 OFFSET '.(($page-1)*20));
  $q->execute([$user,$tenant]);
  $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
  $ids=array_map('intval',array_column($rows,'id'));
  $active=$requested?:($ids[0]??0);
  if($requested&&!in_array($requested,$ids,true))return [];
  $services=[];
  if($active){
   // Service runs belong to the individual user, even inside a shared project.
   $q=$db->prepare('SELECT r.id,r.service_id,r.created_at,r.state FROM service_runs r
    JOIN projects p ON p.tenant_id=r.tenant_id AND p.id=r.project_id AND p.archived_at IS NULL
    JOIN tenant_memberships tm ON tm.tenant_id=r.tenant_id AND tm.user_id=r.user_id AND tm.revoked_at IS NULL
    JOIN project_memberships pm ON pm.tenant_id=r.tenant_id AND pm.project_id=r.project_id AND pm.user_id=r.user_id AND pm.revoked_at IS NULL
    WHERE r.tenant_id=? AND r.user_id=? AND r.project_id=? ORDER BY r.id DESC LIMIT 5');
   $q->execute([$tenant,$user,$active]);
   $services=$q->fetchAll(\PDO::FETCH_ASSOC);
  }
  return compact('rows','total','page','pages','active','services');
 }
 public static function membershipRole(\PDO $db,int $tenant,int $user):?string {
  $q=$db->prepare('SELECT role FROM tenant_memberships WHERE tenant_id=:t AND user_id=:u AND revoked_at IS NULL LIMIT 1');$q->execute(['t'=>$tenant,'u'=>$user]);$role=$q->fetchColumn();return is_string($role)?$role:null;
 }
 public static function listArchivedForManager(\PDO $db,int $tenant,int $user,int $limit=50):array {
  if($tenant<1||$user<1)throw new \InvalidArgumentException('INVALID_SCOPE');$role=self::membershipRole($db,$tenant,$user);if(!in_array($role,['owner','admin'],true))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT id,hostname,created_at,archived_at,archived_by_user_id FROM projects WHERE tenant_id=? AND archived_at IS NOT NULL ORDER BY archived_at DESC,id DESC LIMIT '.max(1,min(50,$limit)));$q->execute([$tenant]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
}
