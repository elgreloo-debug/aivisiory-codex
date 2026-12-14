<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/Policy.php';require_once __DIR__.'/../Platform/PlatformAuth.php';
use AIVisiory\Platform\PlatformAuth;
final class LegalHold {
 public static function unheldSql(string $alias):string {
  if(!preg_match('/^[a-z]+$/D',$alias))throw new \InvalidArgumentException('INVALID_SQL_ALIAS');
  return "NOT EXISTS (SELECT 1 FROM data_legal_holds h WHERE h.released_at IS NULL AND ((h.scope='PROJECT' AND h.subject_id=$alias.project_id AND h.tenant_id=$alias.tenant_id) OR (h.scope='ACCOUNT' AND h.subject_id IN (SELECT tm.user_id FROM tenant_memberships tm WHERE tm.tenant_id=$alias.tenant_id))))";
 }
 public static function assertUnheld(\PDO $db,int $tenant,int $project):void {if(self::activeForProject($db,$tenant,$project))throw new \DomainException('LEGAL_HOLD');}
 private static function admin(\PDO $db,array $session,bool $write):int {
  $identity=PlatformAuth::requireSession($session);$id=$identity['id'];$q=$db->prepare('SELECT enabled,role FROM platform_administrators WHERE id=?'.($write?' FOR UPDATE':''));$q->execute([$id]);$row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row||!(bool)$row['enabled']||$row['role']!==$identity['role']||!in_array($row['role'],$write?['owner','operator']:['owner','operator','auditor'],true))throw new \RuntimeException('FORBIDDEN');return $id;
 }
 public static function activeForProject(\PDO $db,int $tenant,int $project):array {
  $q=$db->prepare("SELECT id,scope,subject_id FROM data_legal_holds WHERE released_at IS NULL AND ((scope='PROJECT' AND subject_id=? AND tenant_id=?) OR (scope='ACCOUNT' AND subject_id IN (SELECT user_id FROM tenant_memberships WHERE tenant_id=?))) ORDER BY id");$q->execute([$project,$tenant,$tenant]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 public static function activeForAccount(\PDO $db,int $user):array {
  $q=$db->prepare("SELECT id,scope,subject_id FROM data_legal_holds WHERE released_at IS NULL AND ((scope='ACCOUNT' AND subject_id=?) OR (scope='PROJECT' AND subject_id IN (SELECT project_id FROM project_memberships WHERE user_id=?))) ORDER BY id");$q->execute([$user,$user]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 public static function list(\PDO $db,array $session,string $scope,int $subject):array {
  self::admin($db,$session,false);self::validate($scope,$subject);$q=$db->prepare('SELECT id,scope,subject_id,tenant_id,reason_code,created_at,released_at FROM data_legal_holds WHERE scope=? AND subject_id=? ORDER BY id DESC LIMIT 50');$q->execute([$scope,$subject]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 private static function validate(string $scope,int $subject):void{if(!in_array($scope,['PROJECT','ACCOUNT'],true)||$subject<1)throw new \InvalidArgumentException('INVALID_HOLD_SCOPE');}
 public static function set(\PDO $db,array $session,string $scope,int $subject,string $reason):int {
  self::validate($scope,$subject);if(!in_array($reason,['LEGAL_REQUEST','DISPUTE','SECURITY_REVIEW','OPERATOR_REVIEW'],true))throw new \InvalidArgumentException('INVALID_HOLD_REASON');if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');$db->beginTransaction();
  try{Policy::lock($db);$admin=self::admin($db,$session,true);$table=$scope==='PROJECT'?'projects':'users';$q=$db->prepare('SELECT '.($scope==='PROJECT'?'tenant_id':'id').' FROM '.$table.' WHERE id=? FOR UPDATE');$q->execute([$subject]);$found=$q->fetchColumn();if($found===false)throw new \DomainException('HOLD_SUBJECT_NOT_FOUND');$tenant=$scope==='PROJECT'?(int)$found:null;
   $q=$db->prepare('SELECT id,reason_code FROM data_legal_holds WHERE scope=? AND subject_id=? AND released_at IS NULL FOR UPDATE');$q->execute([$scope,$subject]);$old=$q->fetch(\PDO::FETCH_ASSOC);if($old){if($old['reason_code']!==$reason)throw new \DomainException('HOLD_REASON_CONFLICT');$db->commit();return (int)$old['id'];}
   $q=$db->prepare('INSERT INTO data_legal_holds(scope,subject_id,tenant_id,reason_code,created_by_admin_id,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())');$q->execute([$scope,$subject,$tenant,$reason,$admin]);$id=(int)$db->lastInsertId();Policy::audit($db,$tenant,$scope,$subject,null,$admin,'HOLD_SET',bin2hex(random_bytes(16)),Policy::hash([$scope,$subject,$reason]),['hold_id'=>$id,'reason_code'=>$reason]);$db->commit();return $id;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function release(\PDO $db,array $session,int $hold):void {
  if($hold<1||$db->inTransaction())throw new \InvalidArgumentException('INVALID_HOLD');$db->beginTransaction();
  try{Policy::lock($db);$admin=self::admin($db,$session,true);$q=$db->prepare('SELECT * FROM data_legal_holds WHERE id=? FOR UPDATE');$q->execute([$hold]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row)throw new \DomainException('HOLD_NOT_FOUND');if($row['released_at']!==null){$db->commit();return;}
   $table=$row['scope']==='PROJECT'?'projects':'users';$q=$db->prepare('SELECT id FROM '.$table.' WHERE id=? FOR UPDATE');$q->execute([$row['subject_id']]);if($q->fetchColumn()===false)throw new \DomainException('HOLD_SUBJECT_NOT_FOUND');
   $q=$db->prepare('UPDATE data_legal_holds SET released_at=UTC_TIMESTAMP(),released_by_admin_id=? WHERE id=?');$q->execute([$admin,$hold]);Policy::audit($db,$row['tenant_id']===null?null:(int)$row['tenant_id'],$row['scope'],(int)$row['subject_id'],null,$admin,'HOLD_RELEASED',bin2hex(random_bytes(16)),Policy::hash([$hold]),['hold_id'=>$hold]);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
