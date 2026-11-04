<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
final class Policy {
 public static function readLock(\PDO $db):void {if(!$db->inTransaction())throw new \LogicException('TRANSACTION_REQUIRED');if($db->query('SELECT id FROM data_lifecycle_mutex WHERE id=1 FOR SHARE')->fetchColumn()===false)throw new \RuntimeException('LIFECYCLE_MUTEX_MISSING');}
 public static function lock(\PDO $db):void {if(!$db->inTransaction())throw new \LogicException('TRANSACTION_REQUIRED');if($db->query('SELECT id FROM data_lifecycle_mutex WHERE id=1 FOR UPDATE')->fetchColumn()===false)throw new \RuntimeException('LIFECYCLE_MUTEX_MISSING');}
 public static function load():array {
  $p=json_decode((string)file_get_contents(__DIR__.'/../../config/data_lifecycle_policy.json'),true,32,JSON_THROW_ON_ERROR);
  if(($p['version']??null)!=='data-lifecycle-local-20261103')throw new \RuntimeException('DATA_POLICY_UNAVAILABLE');
  foreach(['project_delete_order','project_id_only','protected_project_tables'] as $key)foreach($p[$key]??[] as $table)if(!is_string($table)||!preg_match('/^[a-z][a-z0-9_]*$/D',$table))throw new \RuntimeException('INVALID_DATA_POLICY');
  return $p;
 }
 public static function identifier(string $name):string {if(!preg_match('/^[a-z][a-z0-9_]*$/D',$name))throw new \RuntimeException('INVALID_SCHEMA_IDENTIFIER');return '`'.$name.'`';}
 public static function hash(array $plan):string {return hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
 public static function audit(\PDO $db,?int $tenant,string $scope,int $subject,?int $user,?int $admin,string $action,string $key,string $hash,array $result):int {
  $q=$db->prepare('INSERT INTO data_deletion_events(tenant_id,scope,subject_id,actor_user_id,actor_admin_id,action,request_key,plan_sha256,result_json,recorded_at) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())');$q->execute([$tenant,$scope,$subject,$user,$admin,$action,$key,$hash,json_encode($result,JSON_THROW_ON_ERROR)]);return (int)$db->lastInsertId();
 }
 public static function requestKey(string $key):void{if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new \InvalidArgumentException('INVALID_REQUEST_KEY');}
}
