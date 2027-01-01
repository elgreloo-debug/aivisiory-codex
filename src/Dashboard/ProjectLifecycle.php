<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
require_once __DIR__.'/../Security.php';require_once __DIR__.'/ProjectRepository.php';
use AIVisiory\Security\Security;
use AIVisiory\Ui\Grid;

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
   // Project row is locked together with memberships; repeated requests are
   // successful no-ops and must not manufacture extra transition events.
   $q=$db->prepare('SELECT archived_at,archived_by_user_id FROM projects WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$project,$tenant]);$before=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$before)throw new \RuntimeException('PROJECT_NOT_FOUND');
   if(($before['archived_at']!==null)===$archive){$db->commit();return;}
   $sql=$archive?'UPDATE projects SET archived_at=UTC_TIMESTAMP(),archived_by_user_id=? WHERE id=? AND tenant_id=?':'UPDATE projects SET archived_at=NULL,archived_by_user_id=NULL WHERE id=? AND tenant_id=?';
   $q=$db->prepare($sql);$q->execute($archive?[$user,$project,$tenant]:[$project,$tenant]);if($q->rowCount()!==1)throw new \RuntimeException('PROJECT_NOT_FOUND');
   $q=$db->prepare('SELECT archived_at,archived_by_user_id FROM projects WHERE id=? AND tenant_id=?');$q->execute([$project,$tenant]);$after=$q->fetch(\PDO::FETCH_ASSOC);
   $q=$db->prepare('INSERT INTO project_lifecycle_events(tenant_id,project_id,actor_user_id,event_type,before_archived_at,after_archived_at,before_archived_by_user_id,after_archived_by_user_id,recorded_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())');
   $q->execute([$tenant,$project,$user,$archive?'ARCHIVED':'RESTORED',$before['archived_at'],$after['archived_at'],$before['archived_by_user_id'],$after['archived_by_user_id']]);$db->commit();

  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function events(\PDO $db,int $tenant,int $user,int $project,int $limit=20,int $beforeId=PHP_INT_MAX,?Grid $grid=null,array $actions=[]):array {
  if(!Security::projectAccess($db,$tenant,$user,$project)||!in_array(ProjectRepository::membershipRole($db,$tenant,$user),['owner','admin'],true))throw new \RuntimeException('FORBIDDEN');
  if($beforeId<1)throw new \InvalidArgumentException('INVALID_CURSOR');$limit=max(1,min(50,$limit));
  $args=[$user,$tenant,$project,$beforeId];
  $action=Grid::eventLabels($db,'e.event_type',$actions);
  $filter=$grid?->filter(['e.recorded_at',$action,'e.actor_user_id','e.before_archived_at','e.after_archived_at'],$args)??'';
  $order=$grid?->order(['at'=>'e.recorded_at','action'=>$action,'actor'=>'e.actor_user_id','before'=>'e.before_archived_at','after'=>'e.after_archived_at'],'e.id DESC')??'e.id DESC';
  $q=$db->prepare("SELECT COUNT(*) OVER() AS total,e.id,e.event_type,e.actor_user_id,e.before_archived_at,e.after_archived_at,
      e.before_archived_by_user_id,e.after_archived_by_user_id,e.recorded_at
    FROM project_lifecycle_events e
    JOIN tenant_memberships tm ON tm.tenant_id=e.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL AND tm.role IN ('owner','admin')
    JOIN project_memberships pm ON pm.tenant_id=e.tenant_id AND pm.project_id=e.project_id AND pm.user_id=tm.user_id AND pm.revoked_at IS NULL
    WHERE e.tenant_id=? AND e.project_id=? AND e.id<?".$filter.' ORDER BY '.$order.
    ' LIMIT '.($grid?->limit??$limit).' OFFSET '.($grid?->offset??0));
  $q->execute($args);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 public static function archive(\PDO $db,int $tenant,int $user,int $project):void {
  self::manage($db,$tenant,$user,$project,true);
 }
 public static function restore(\PDO $db,int $tenant,int $user,int $project):void {self::manage($db,$tenant,$user,$project,false);}
}
