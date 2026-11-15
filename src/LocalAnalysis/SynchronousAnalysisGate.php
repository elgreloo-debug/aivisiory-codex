<?php
declare(strict_types=1);
namespace AIVisiory\LocalAnalysis;
require_once __DIR__.'/LocalReportStore.php';require_once __DIR__.'/../ServiceWorkbench/PilotLimits.php';
/** Connection-scoped pilot HTTP admission, independent of durable queue accounting. */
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
  $s=$db->prepare('SELECT CASE WHEN IS_USED_LOCK(?)=CONNECTION_ID() THEN -1 ELSE GET_LOCK(?,0) END');$s->execute([$name,$name]);$value=$s->fetchColumn();
  if((string)$value==='-1')throw new \LogicException('SYNCHRONOUS_ADMISSION_REENTRANT');
  if((string)$value==='0')throw new \RuntimeException('SYNCHRONOUS_ANALYSIS_BUSY');
  if((string)$value!=='1')throw new \RuntimeException('SYNCHRONOUS_ADMISSION_UNAVAILABLE');
  return $name;
 }
 public static function release(\PDO $db,?string $name):void {
  if($name===null)return;$s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$name]);if((string)$s->fetchColumn()!=='1')throw new \RuntimeException('SYNCHRONOUS_ADMISSION_RELEASE_FAILED');
 }
}
