<?php
declare(strict_types=1);
namespace AIVisiory\Growth;
require_once __DIR__.'/../Dashboard/ProjectRepository.php';
use AIVisiory\Dashboard\ProjectRepository;
use AIVisiory\Security\Security;
/** Tenant-scoped, non-billable action progress; no provider calls. */
final class ActionTracker {
 public const STATUSES=['SUGGESTED','PLANNED','IN_PROGRESS','IMPLEMENTED','DISMISSED'];
 public static function transition(string $from,string $to):bool {
  return in_array($to,match($from){
   'SUGGESTED'=>['PLANNED','DISMISSED'],
   'PLANNED'=>['IN_PROGRESS','DISMISSED'],
   'IN_PROGRESS'=>['IMPLEMENTED','PLANNED','DISMISSED'],
   'IMPLEMENTED'=>['IN_PROGRESS'],
   'DISMISSED'=>['PLANNED'],
   default=>[]},true);
 }
 public static function save(\PDO $db,int $tenant,int $user,int $project,array $action):array {
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $id=$action['id']??null;$url=$action['url']??null;$kind=$action['kind']??null;
  if(!is_string($id)||!preg_match('/^[a-f0-9]{20}$/D',$id)||!is_string($url)||strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||!in_array($kind,['CTR_REVIEW','NEAR_PAGE_ONE'],true)||!hash_equals(substr(hash('sha256',$kind.'|'.$url),0,20),$id))throw new \InvalidArgumentException('INVALID_ACTION');
  $e=$action['verification']['baseline']??null;
  if(!is_array($e)||($e['source']??null)!=='GSC'||!isset($e['impressions'],$e['clicks'],$e['average_position'])||!is_numeric($e['impressions'])||!is_numeric($e['clicks'])||!is_numeric($e['average_position'])||!is_finite((float)$e['impressions'])||!is_finite((float)$e['clicks'])||!is_finite((float)$e['average_position'])||(float)$e['impressions']<0||(float)$e['clicks']<0||(float)$e['clicks']>(float)$e['impressions']||(float)$e['average_position']<1)throw new \InvalidArgumentException('INVALID_BASELINE');
  $db->beginTransaction();try {
   Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $q=$db->prepare('INSERT INTO growth_actions (tenant_id,project_id,action_key,url,kind,baseline_json,created_by) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE action_key=action_key');
   $q->execute([$tenant,$project,$id,$url,$kind,json_encode($e,JSON_THROW_ON_ERROR),$user]);
   $q=$db->prepare('SELECT id,status FROM growth_actions WHERE tenant_id=? AND project_id=? AND action_key=? FOR UPDATE');$q->execute([$tenant,$project,$id]);$row=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$row)throw new \RuntimeException('ACTION_NOT_FOUND');
   $db->commit();return ['id'=>(int)$row['id'],'status'=>(string)$row['status'],'action_key'=>$id];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function changeStatus(\PDO $db,int $tenant,int $user,int $project,int $actionId,string $expected,string $next,?string &$updatedAt=null):bool {
  if($actionId<1||!in_array($expected,self::STATUSES,true)||!self::transition($expected,$next))throw new \InvalidArgumentException('INVALID_TRANSITION');
  $db->beginTransaction();try {
   Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $q=$db->prepare('UPDATE growth_actions SET status=?,updated_by=? WHERE id=? AND tenant_id=? AND project_id=? AND status=?');
   $q->execute([$next,$user,$actionId,$tenant,$project,$expected]);$changed=$q->rowCount()===1;
   $updatedAt=null;
   if($changed){
    $time=$db->prepare("SELECT updated_at FROM growth_actions WHERE id=? AND tenant_id=? AND project_id=?");
    $time->execute([$actionId,$tenant,$project]);$updatedAt=(string)$time->fetchColumn();
   }
   $db->commit();return $changed;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function list(\PDO $db,int $tenant,int $user,int $project,int $limit=50,int $beforeId=0):array {
  if($limit<1||$limit>100||$beforeId<0)throw new \InvalidArgumentException('INVALID_PAGINATION');
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $sql='SELECT id,action_key,url,kind,status,created_at,updated_at FROM growth_actions WHERE tenant_id=? AND project_id=?';
  $params=[$tenant,$project];if($beforeId>0){$sql.=' AND id<?';$params[]=$beforeId;}
  $sql.=' ORDER BY id DESC LIMIT '.(int)$limit;
  $q=$db->prepare($sql);$q->execute($params);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  return $rows;
 }
}
