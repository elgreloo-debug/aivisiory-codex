<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/DeletionEdges.php';
require_once __DIR__.'/ErasureFields.php';
require_once __DIR__.'/Policy.php';require_once __DIR__.'/LegalHold.php';require_once __DIR__.'/../Security.php';require_once __DIR__.'/../Dashboard/ProjectRepository.php';
use AIVisiory\Security\Security;use AIVisiory\Dashboard\ProjectRepository;
final class ProjectErasure {
 private static function authorize(\PDO $db,int $tenant,int $user,int $project):array {
  Security::lockProjectAccess($db,$tenant,$user,$project);if(!in_array(ProjectRepository::membershipRole($db,$tenant,$user),['owner','admin'],true))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT hostname,archived_at FROM projects WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$project,$tenant]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row)throw new \RuntimeException('FORBIDDEN');return $row;
 }
 private static function schema(\PDO $db,array $policy):array {
  $actual=$db->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='project_id' ORDER BY TABLE_NAME")->fetchAll(\PDO::FETCH_COLUMN);$reviewed=array_merge($policy['project_delete_order'],$policy['protected_project_tables']);sort($reviewed,SORT_STRING);return array_merge(array_diff($actual,$reviewed),ErasureFields::project($db,$policy),
   DeletionEdges::unknown($db,array_merge(['projects','user_notifications'],$policy['project_delete_order']),true));
 }
 private static function count(\PDO $db,string $sql,array $args):int{$q=$db->prepare($sql);$q->execute($args);return (int)$q->fetchColumn();}
 private static function build(\PDO $db,int $tenant,int $project,array $row):array {
  $policy=Policy::load();$unknown=self::schema($db,$policy);$counts=[];
  foreach($policy['project_delete_order'] as $table){$where=in_array($table,$policy['project_id_only'],true)?'project_id=?':'tenant_id=? AND project_id=?';$counts[$table]=self::count($db,'SELECT COUNT(*) FROM '.Policy::identifier($table).' WHERE '.$where,in_array($table,$policy['project_id_only'],true)?[$project]:[$tenant,$project]);}
  foreach(['service_import_chunks','service_import_row_keys'] as $table)$counts[$table]=self::count($db,'SELECT COUNT(*) FROM '.Policy::identifier($table).' c JOIN service_import_sessions s ON s.id=c.session_id WHERE s.tenant_id=? AND s.project_id=?',[$tenant,$project]);
  $counts['user_notifications']=self::count($db,"SELECT COUNT(*) FROM user_notifications n JOIN local_page_reports r ON r.id=n.resource_id AND r.tenant_id=n.tenant_id WHERE n.event_type='report_ready' AND r.tenant_id=? AND r.project_id=?",[$tenant,$project]);
  $active=self::count($db,"SELECT COUNT(*) FROM offline_analysis_jobs WHERE project_id=? AND status NOT IN ('SUCCEEDED','FAILED','REJECTED')",[$project])+self::count($db,"SELECT COUNT(*) FROM seo_jobs WHERE tenant_id=? AND project_id=? AND status IN ('queued','running')",[$tenant,$project])+self::count($db,"SELECT COUNT(*) FROM network_analysis_runs WHERE tenant_id=? AND project_id=? AND state='CAPTURING'",[$tenant,$project]);
  foreach(['large_dataset_rows','large_dataset_chunks'] as $table)$counts[$table]=self::count($db,'SELECT COUNT(*) FROM '.Policy::identifier($table).' c JOIN large_datasets s ON s.id=c.dataset_id WHERE s.tenant_id=? AND s.project_id=?',[$tenant,$project]);
  $imports=self::count($db,"SELECT COUNT(*) FROM service_import_sessions WHERE tenant_id=? AND project_id=? AND state='OPEN'",[$tenant,$project]);$imports+=self::count($db,"SELECT COUNT(*) FROM large_datasets WHERE tenant_id=? AND project_id=? AND state='OPEN'",[$tenant,$project]);$monitors=self::count($db,'SELECT COUNT(*) FROM service_monitor_rules WHERE tenant_id=? AND project_id=? AND is_active=1',[$tenant,$project]);
  $active+=self::count($db,"SELECT COUNT(*) FROM groq_execution_jobs WHERE tenant_id=? AND project_id=? AND state IN ('QUOTED','QUEUED','RUNNING','REVIEW_REQUIRED')",[$tenant,$project]);$financial=self::count($db,'SELECT COUNT(*) FROM offline_job_billing_links WHERE project_id=?',[$project])+self::count($db,'SELECT COUNT(*) FROM groq_execution_jobs WHERE tenant_id=? AND project_id=? AND operation_id IS NOT NULL',[$tenant,$project]);$holds=LegalHold::activeForProject($db,$tenant,$project);$blocked=[];
  if($row['archived_at']===null)$blocked[]='ARCHIVE_REQUIRED';if($unknown)$blocked[]='SCHEMA_NOT_REVIEWED';if($holds)$blocked[]='LEGAL_HOLD';if($active)$blocked[]='ACTIVE_WORK';if($imports)$blocked[]='OPEN_IMPORTS';if($monitors)$blocked[]='ACTIVE_MONITORING';if($financial)$blocked[]='FINANCIAL_RETENTION_REQUIRED';
  $plan=['policy_version'=>$policy['version'],'tenant_id'=>$tenant,'project_id'=>$project,'archived_at'=>$row['archived_at'],'delete_counts'=>$counts,'active_work'=>$active,'open_imports'=>$imports,'active_monitoring'=>$monitors,'financial_links'=>$financial,'hold_ids'=>array_map(static fn($h)=>(int)$h['id'],$holds),'unreviewed_tables'=>$unknown,'blocked'=>$blocked,'retained_categories'=>$policy['retained_categories']];$plan['sha256']=Policy::hash($plan);return $plan;
 }
 public static function preview(\PDO $db,int $tenant,int $user,int $project):array {
  if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');$db->beginTransaction();try{Policy::lock($db);$row=self::authorize($db,$tenant,$user,$project);$plan=self::build($db,$tenant,$project,$row);$plan['confirmation_hostname']=$row['hostname'];$db->commit();return $plan;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function purge(\PDO $db,int $tenant,int $user,int $project,string $hostname,string $expectedHash,string $requestKey):array {
  Policy::requestKey($requestKey);if(!preg_match('/^[a-f0-9]{64}$/D',$expectedHash)||$db->inTransaction())throw new \InvalidArgumentException('INVALID_DELETION_REQUEST');$db->beginTransaction();
  try{Policy::lock($db);
   $q=$db->prepare("SELECT id,actor_user_id,tenant_id,plan_sha256,result_json,action FROM data_deletion_events WHERE scope='PROJECT' AND subject_id=? AND request_key=? FOR UPDATE");$q->execute([$project,$requestKey]);$old=$q->fetch(\PDO::FETCH_ASSOC);
   if($old){if((int)$old['actor_user_id']!==$user||(int)$old['tenant_id']!==$tenant||!in_array(ProjectRepository::membershipRole($db,$tenant,$user),['owner','admin'],true))throw new \RuntimeException('FORBIDDEN');if(!hash_equals($old['plan_sha256'],$expectedHash)||$old['action']!=='PROJECT_PURGED')throw new \DomainException('DELETION_REPLAY_CONFLICT');$result=json_decode($old['result_json'],true,32,JSON_THROW_ON_ERROR);$result['replayed']=true;$result['audit_event_id']=(int)$old['id'];$db->commit();return $result;}
   $row=self::authorize($db,$tenant,$user,$project);if(!hash_equals($row['hostname'],$hostname))throw new \InvalidArgumentException('CONFIRMATION_MISMATCH');
   // Lock jobs while reviewing terminal state; they cannot begin during erasure.
   $q=$db->prepare('SELECT id FROM offline_analysis_jobs WHERE project_id=? ORDER BY id FOR UPDATE');$q->execute([$project]);$q->fetchAll();$q=$db->prepare('SELECT id FROM seo_jobs WHERE tenant_id=? AND project_id=? ORDER BY id FOR UPDATE');$q->execute([$tenant,$project]);$q->fetchAll();
   $plan=self::build($db,$tenant,$project,$row);if(!hash_equals($plan['sha256'],$expectedHash))throw new \DomainException('DELETION_PLAN_CHANGED');if($plan['blocked'])throw new \DomainException('DELETION_BLOCKED');
   $policy=Policy::load();$q=$db->prepare("DELETE n FROM user_notifications n JOIN local_page_reports r ON r.id=n.resource_id AND r.tenant_id=n.tenant_id WHERE n.event_type='report_ready' AND r.tenant_id=? AND r.project_id=?");$q->execute([$tenant,$project]);
   foreach($policy['project_delete_order'] as $table){$only=in_array($table,$policy['project_id_only'],true);$q=$db->prepare('DELETE FROM '.Policy::identifier($table).' WHERE '.($only?'project_id=?':'tenant_id=? AND project_id=?'));$q->execute($only?[$project]:[$tenant,$project]);}
   $q=$db->prepare('DELETE FROM projects WHERE id=? AND tenant_id=?');$q->execute([$project,$tenant]);if($q->rowCount()!==1)throw new \RuntimeException('PROJECT_PURGE_CONFLICT');
   $result=['project_id'=>$project,'deleted_counts'=>$plan['delete_counts'],'retained_categories'=>$plan['retained_categories'],'replayed'=>false];$event=Policy::audit($db,$tenant,'PROJECT',$project,$user,null,'PROJECT_PURGED',$requestKey,$expectedHash,$result);$result['audit_event_id']=$event;$db->commit();return $result;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
