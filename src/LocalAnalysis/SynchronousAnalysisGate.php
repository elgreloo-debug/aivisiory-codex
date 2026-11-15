<?php
declare(strict_types=1);
namespace AIVisiory\LocalAnalysis;
require_once __DIR__.'/LocalReportStore.php';require_once __DIR__.'/../Services/ProjectQueueLimits.php';require_once __DIR__.'/../ServiceWorkbench/PilotLimits.php';
/** Connection-scoped pilot HTTP admission, sharing the active project budget with durable queues. */
final class SynchronousAnalysisGate {
 public static function applies(string $method,string $kind,array $request):bool {
  if($method==='GET'){
   // Match route precedence: controls do not render reports, even with export parameters.
   if($kind==='service'){
    if(array_key_exists('groq_action',$request)||isset($request['monitor_action']))return false;
    if(isset($request['compare_baseline']))return true;
    return isset($request['report_id'])&&in_array($request['format']??null,['pdf','csv'],true);
   }
   return $kind==='page_set'&&isset($request['report_id'])&&($request['format']??null)==='pdf';
  }
  if($method!=='POST')return false;
  if(in_array($kind,['local','page_set'],true))return true;
  if($kind!=='service')return false;
  if(array_key_exists('groq_action',$request))return $request['groq_action']==='import';
  if(isset($request['monitor_action']))return false;
  return true;
 }
 public static function acquire(\PDO $db,int $tenant,int $user,int $project):?string {
  if(!\AIVisiory\ServiceWorkbench\PilotLimits::enabled())return null;
  if($db->inTransaction())throw new \LogicException('SYNC_ADMISSION_REQUIRES_NO_TRANSACTION');
  // Check access before revealing whether the project is busy; stores check again at write time.
  LocalReportStore::project($db,$tenant,$user,$project);
  $schema=(string)$db->query('SELECT DATABASE()')->fetchColumn();$name='aivisiory:sync:'.substr(hash('sha256',$schema.':'.$tenant.':'.$project),0,40);
  $s=$db->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');$s->execute([$name]);
  if((string)$s->fetchColumn()==='1')throw new \LogicException('SYNCHRONOUS_ADMISSION_REENTRANT');
  $mutex=null;$locked=false;
  try{
   // Serialize the short admission check with all worker claims, not with the work itself.
   $mutex=\AIVisiory\Services\ProjectQueueLimits::begin($db,'offline',$project);
   \AIVisiory\Services\ProjectQueueLimits::capacity($db,'offline',$project,true);
   $s=$db->prepare('SELECT GET_LOCK(?,0)');$s->execute([$name]);$value=$s->fetchColumn();
   if((string)$value==='0')throw new \RuntimeException('SYNCHRONOUS_ANALYSIS_BUSY');
   if((string)$value!=='1')throw new \RuntimeException('SYNCHRONOUS_ADMISSION_UNAVAILABLE');
   $locked=true;$db->commit();return $name;
  }catch(\Throwable $e){
   if($db->inTransaction())$db->rollBack();
   if($locked)self::release($db,$name);
   if(in_array($e->getMessage(),['PROJECT_ACTIVE_LIMIT','PROJECT_QUEUE_BUSY'],true))throw new \RuntimeException('SYNCHRONOUS_ANALYSIS_BUSY');
   throw $e;
  }finally{\AIVisiory\Services\ProjectQueueLimits::release($db,$mutex);}
 }
 public static function release(\PDO $db,?string $name):void {
  if($name===null)return;$s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$name]);if((string)$s->fetchColumn()!=='1')throw new \RuntimeException('SYNCHRONOUS_ADMISSION_RELEASE_FAILED');
 }
}
