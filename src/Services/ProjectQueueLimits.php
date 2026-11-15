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
 /** Project expression is server-owned: either a parameter or the fixed candidate alias. */
 private static function countSql(bool $active,string $project):string {
  $offline=$active?"'RUNNING'":"'VALIDATED'";$seo=$active?"'running'":"'queued'";$groq=$active?"'RUNNING','REVIEW_REQUIRED'":"'QUEUED'";
  return "((SELECT COUNT(*) FROM offline_analysis_jobs WHERE project_id=$project AND status IN($offline))+(SELECT COUNT(*) FROM seo_jobs WHERE project_id=$project AND status IN($seo))+(SELECT COUNT(*) FROM groq_execution_jobs WHERE project_id=$project AND state IN($groq)))";
 }
 /** Used only with the server-owned queue candidate alias q. Claim must recheck under mutex. */
 public static function eligibleSql():string {return self::countSql(true,'q.project_id').'<'.P::MAX_ACTIVE_JOBS;}
 public static function release(\PDO $db,?string $name):void {if($name!==null){$s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$name]);}}
 public static function capacity(\PDO $db,string $queue,int $project,bool $active):void {
  if(!P::enabled())return;
  if(!$db->inTransaction())throw new \LogicException('QUEUE_TRANSACTION_REQUIRED');
  if(!in_array($queue,['offline','seo','groq'],true)||$project<1)throw new \InvalidArgumentException('INVALID_QUEUE_SCOPE');
  $s=$db->prepare('SELECT '.self::countSql($active,'?'));$s->execute([$project,$project,$project]);
  if((int)$s->fetchColumn()>=($active?P::MAX_ACTIVE_JOBS:P::MAX_QUEUED_JOBS))throw new \RuntimeException($active?'PROJECT_ACTIVE_LIMIT':'PROJECT_QUEUE_LIMIT');
 }
}
