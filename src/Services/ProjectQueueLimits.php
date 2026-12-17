<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/../ServiceWorkbench/PilotLimits.php';
use AIVisiory\ServiceWorkbench\PilotLimits as P;
/** Shared project budget; short schema-wide admission mutex, never held during work. */
final class ProjectQueueLimits {
 public static function begin(\PDO $db,string $queue,int $project):?string {
  if($db->inTransaction())throw new \LogicException('NESTED_QUEUE_TRANSACTION');
  if(!P::enabled()){$db->beginTransaction();return null;}
  $name=self::acquire($db,$queue,$project);
  try{$db->beginTransaction();return $name;}catch(\Throwable $e){self::release($db,$name);throw $e;}
 }
 /** Shared mutex is acquired before the transaction so counts use a fresh snapshot. */
 public static function acquire(\PDO $db,string $queue,int $project):?string {
  if($db->inTransaction())throw new \LogicException('NESTED_QUEUE_TRANSACTION');
  if(!P::enabled())return null;
  if(!in_array($queue,['offline','seo','seo-claim','groq'],true)||$project<0||($project===0&&$queue!=='seo-claim'))throw new \InvalidArgumentException('INVALID_QUEUE_SCOPE');
  $schema=(string)$db->query('SELECT DATABASE()')->fetchColumn();$name='aivisiory:queue:shared:'.substr(hash('sha256',$schema),0,32);
  $s=$db->prepare('SELECT GET_LOCK(?,5)');$s->execute([$name]);if((int)$s->fetchColumn()!==1)throw new \RuntimeException('PROJECT_QUEUE_BUSY');return $name;
 }
 /** Project/select expressions are private server-owned constants, never browser input. */
 private static function stateQueries(bool $active,string $project,string $select):array {
  $offline=$active?"'RUNNING'":"'VALIDATED'";$seo=$active?"'running'":"'queued'";$groq=$active?"'RUNNING','REVIEW_REQUIRED'":"'QUEUED'";
  return ["SELECT $select FROM offline_analysis_jobs WHERE project_id=$project AND status IN($offline)","SELECT $select FROM seo_jobs WHERE project_id=$project AND status IN($seo)","SELECT $select FROM groq_execution_jobs WHERE project_id=$project AND state IN($groq)"];
 }
 private static function countSql(bool $active,string $project):string {return '('.implode('+',array_map(static fn($sql)=>'('.$sql.')',self::stateQueries($active,$project,'COUNT(*)'))).')';}
 /** Same lock identity as the HTTP gate; expressions are server-owned only. */
 private static function syncLockSql(string $tenant,string $project):string {
  return "CONCAT('aivisiory:sync:',LEFT(SHA2(CONCAT(DATABASE(),':',$tenant,':',$project),256),40))";
 }
 /** At active cap1 all three sources must be empty. Claim rechecks under mutex. */
 public static function eligibleSql():string {
  $sync='IS_USED_LOCK('.self::syncLockSql('q.tenant_id','q.project_id').') IS NULL';
  if(P::MAX_ACTIVE_JOBS!==1)return '('.self::countSql(true,'q.project_id').'+IF('.$sync.',0,1))<'.P::MAX_ACTIVE_JOBS;
  return $sync.' AND '.implode(' AND ',array_map(static fn($sql)=>'NOT EXISTS('.$sql.')',self::stateQueries(true,'q.project_id','1')));
 }
 /** Current actor authorization for SEO selection; only server-owned aliases allowed. */
 public static function seoActorSql(string $alias):string {
  if(!in_array($alias,['q','seo_jobs'],true))throw new \InvalidArgumentException('INVALID_QUEUE_ALIAS');
  return "EXISTS(SELECT 1 FROM tenant_memberships tm JOIN project_memberships pm ON pm.tenant_id=tm.tenant_id AND pm.user_id=tm.user_id JOIN projects p ON p.id=pm.project_id AND p.tenant_id=pm.tenant_id WHERE tm.tenant_id=$alias.tenant_id AND tm.user_id=$alias.user_id AND pm.project_id=$alias.project_id AND tm.revoked_at IS NULL AND pm.revoked_at IS NULL AND p.archived_at IS NULL)";
 }
 /** Authoritative pilot selection queries; identifiers/ordering are server-owned. */
 public static function candidateSql(string $queue):string {
  return match($queue){
   'seo'=>"SELECT q.id FROM seo_jobs q WHERE q.status='queued' AND q.available_at<=UTC_TIMESTAMP() AND q.attempts<3 AND ".self::seoActorSql('q')." AND ".self::eligibleSql()." ORDER BY q.id LIMIT 1",
   'groq'=>"SELECT q.id FROM groq_execution_jobs q WHERE q.state='QUEUED' AND ".self::eligibleSql()." ORDER BY q.created_at,q.id LIMIT 1",
   default=>throw new \InvalidArgumentException('INVALID_QUEUE_SCOPE')
  };
 }
 public static function release(\PDO $db,?string $name):void {if($name!==null){$s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$name]);}}
 public static function capacity(\PDO $db,string $queue,int $project,bool $active):void {
  if(!P::enabled())return;
  if(!$db->inTransaction())throw new \LogicException('QUEUE_TRANSACTION_REQUIRED');
  if(!in_array($queue,['offline','seo','groq'],true)||$project<1)throw new \InvalidArgumentException('INVALID_QUEUE_SCOPE');
  $s=$db->prepare('SELECT '.self::countSql($active,'?'));$s->execute([$project,$project,$project]);
  $count=(int)$s->fetchColumn();
  if($active){$s=$db->prepare('SELECT IS_USED_LOCK('.self::syncLockSql('tenant_id','id').') FROM projects WHERE id=?');$s->execute([$project]);$owner=$s->fetchColumn();if($owner!==null&&$owner!==false)$count++;}
  if($count>=($active?P::MAX_ACTIVE_JOBS:P::MAX_QUEUED_JOBS))throw new \RuntimeException($active?'PROJECT_ACTIVE_LIMIT':'PROJECT_QUEUE_LIMIT');
 }
}
