<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/PlatformAuth.php';

final class OperatorProjects {
 public static function version(\PDO $db,int $operator):string {
  $q=$db->prepare('SELECT COALESCE(MAX(id),0) FROM operator_project_events WHERE operator_id=?');
  $q->execute([$operator]);
  return (string)$q->fetchColumn();
 }
 public static function change(\PDO $db,int $actor,int $project,string $email,string $action,string $revision):void {
  $email=trim($email);
  if($project<1||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)
    ||!in_array($action,['GRANT','REVOKE'],true))throw new \InvalidArgumentException('INVALID_ASSIGNMENT');
  $db->beginTransaction();
  try{
   PlatformAuth::lockOwner($db,$actor);
   $q=$db->prepare('SELECT id,role,enabled FROM platform_administrators WHERE email=? FOR UPDATE');
   $q->execute([$email]);
   $admin=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$admin||($action==='GRANT'&&($admin['role']!=='operator'||!(bool)$admin['enabled'])))
    throw new \InvalidArgumentException('INVALID_OPERATOR');
   $operator=(int)$admin['id'];
   $q=$db->prepare('SELECT tenant_id,archived_at FROM projects WHERE id=? FOR UPDATE');
   $q->execute([$project]);
   $row=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$row||($row['archived_at']!==null&&$action==='GRANT'))throw new \InvalidArgumentException('INVALID_PROJECT');
   $tenant=(int)$row['tenant_id'];
   $q=$db->prepare('SELECT COALESCE(MAX(id),0) FROM operator_project_events WHERE project_id=?');
   $q->execute([$project]);
   if((string)$q->fetchColumn()!==$revision)throw new \RuntimeException('STALE_ASSIGNMENT');
   $q=$db->prepare('SELECT operator_id FROM operator_project_access WHERE operator_id=? AND project_id=?');
   $q->execute([$operator,$project]);
   if(($q->fetchColumn()!==false)===($action==='GRANT'))throw new \RuntimeException('STALE_ASSIGNMENT');
   $sql=$action==='GRANT'?'INSERT INTO operator_project_access(operator_id,project_id,tenant_id) VALUES(?,?,?)'
    :'DELETE FROM operator_project_access WHERE operator_id=? AND project_id=? AND tenant_id=?';
   $db->prepare($sql)->execute([$operator,$project,$tenant]);
   $db->prepare('INSERT INTO operator_project_events(actor_id,operator_id,project_id,tenant_id,action) VALUES(?,?,?,?,?)')
    ->execute([$actor,$operator,$project,$tenant,$action]);
   $event=$db->lastInsertId();
   $db->prepare('INSERT INTO platform_admin_audit(admin_id,event) VALUES(?,?)')
    ->execute([$actor,'PROJECT_'.$action.'#'.$event]);
   $db->commit();
  }catch(\Throwable $e){
   if($db->inTransaction())$db->rollBack();
   throw $e;
  }
 }
}
