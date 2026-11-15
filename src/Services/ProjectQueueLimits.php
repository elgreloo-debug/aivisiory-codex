<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/../ServiceWorkbench/PilotLimits.php';
use AIVisiory\ServiceWorkbench\PilotLimits as P;
/** Per-queue project gates. Uniform pilot configuration on all writers/claimers is required. */
final class ProjectQueueLimits {
 public static function begin(\PDO $db,string $queue,int $project):?string {
  if($db->inTransaction())throw new \LogicException('NESTED_QUEUE_TRANSACTION');
  if(!P::enabled()){$db->beginTransaction();return null;}
  if(!in_array($queue,['offline','seo','seo-claim'],true)||$project<0||($project===0&&$queue!=='seo-claim'))throw new \InvalidArgumentException('INVALID_QUEUE_SCOPE');
  $schema=(string)$db->query('SELECT DATABASE()')->fetchColumn();$name='aivisiory:queue:'.$queue.':'.substr(hash('sha256',$schema.':'.$project),0,32);$s=$db->prepare('SELECT GET_LOCK(?,5)');$s->execute([$name]);if((int)$s->fetchColumn()!==1)throw new \RuntimeException('PROJECT_QUEUE_BUSY');
  try{$db->beginTransaction();return $name;}catch(\Throwable $e){self::release($db,$name);throw $e;}
 }
 public static function release(\PDO $db,?string $name):void {if($name!==null){$s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$name]);}}
 public static function capacity(\PDO $db,string $queue,int $project,bool $active):void {
  if(!P::enabled())return;
  if(!$db->inTransaction())throw new \LogicException('QUEUE_TRANSACTION_REQUIRED');
  [$table,$state]=match($queue){'offline'=>['offline_analysis_jobs',$active?'RUNNING':'VALIDATED'],'seo'=>['seo_jobs',$active?'running':'queued'],default=>throw new \InvalidArgumentException('INVALID_QUEUE_SCOPE')};
  $s=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE project_id=? AND status=?');$s->execute([$project,$state]);
  if((int)$s->fetchColumn()>=($active?P::MAX_ACTIVE_JOBS:P::MAX_QUEUED_JOBS))throw new \RuntimeException($active?'PROJECT_ACTIVE_LIMIT':'PROJECT_QUEUE_LIMIT');
 }
}
