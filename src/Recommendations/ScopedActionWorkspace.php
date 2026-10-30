<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
require_once __DIR__.'/LocalActionProgress.php';
/** Pure scoped state transition contract. Persistence and authorization are the caller's responsibility. */
final class ScopedActionWorkspace {
 private const USER_STATUSES=['OPEN','IN_PROGRESS','USER_MARKED_FIXED','NOT_APPLICABLE'];
 public static function scope(int $tenantId,int $projectId,string $url):string {
  if($tenantId<1||$projectId<1||trim($url)===''||!filter_var($url,FILTER_VALIDATE_URL))throw new \InvalidArgumentException('Invalid action scope');
  $parts=parse_url($url);
  if(!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))throw new \InvalidArgumentException('Invalid action URL');
  $scheme=strtolower($parts['scheme']);$host=strtolower($parts['host']);
  $path=$parts['path']??'/';$query=isset($parts['query'])?'?'.$parts['query']:'';
  $port=isset($parts['port'])?':'.$parts['port']:'';
  return hash('sha256',json_encode([$tenantId,$projectId,$scheme.'://'.$host.$port.$path.$query],JSON_THROW_ON_ERROR));
 }
 public static function initialize(int $tenantId,int $projectId,string $url):array {
  return ['schema'=>'scoped_action_workspace_v1','scope'=>self::scope($tenantId,$projectId,$url),'revision'=>0,'records'=>[]];
 }
 public static function overlay(array $workspace,array $view,int $tenantId,int $projectId,string $url):array {
  self::assertWorkspace($workspace,self::scope($tenantId,$projectId,$url));
  return LocalActionProgress::apply($view,$workspace['records']);
 }
 public static function transition(array $workspace,array $view,int $tenantId,int $projectId,string $url,int $expectedRevision,string $taskId,string $nextStatus):array {
  self::assertWorkspace($workspace,self::scope($tenantId,$projectId,$url));
  if($expectedRevision!==$workspace['revision'])throw new \RuntimeException('STALE_REVISION');
  if(!in_array($nextStatus,self::USER_STATUSES,true))throw new \InvalidArgumentException('Status requires independent verification or is invalid');
  $overlay=LocalActionProgress::apply($view,$workspace['records']);
  foreach($overlay['tasks'] as $task){
   if(!hash_equals($task['id'],$taskId))continue;
   if(in_array($taskId,$overlay['stale_progress'],true))throw new \RuntimeException('STALE_EVIDENCE');
   if(($task['status']??'OPEN')==='VERIFIED_FIXED')throw new \RuntimeException('Verified task cannot be overwritten without recheck');
   if($nextStatus==='USER_MARKED_FIXED'&&($task['status']??'OPEN')==='NOT_APPLICABLE')throw new \InvalidArgumentException('Invalid transition');
   $workspace['records'][$taskId]=['status'=>$nextStatus,'fingerprint'=>$task['fingerprint']];
   $workspace['revision']++;
   return $workspace;
  }
  throw new \InvalidArgumentException('Unknown task');
 }
 private static function assertWorkspace(array $workspace,string $scope):void {
  if(($workspace['schema']??null)!=='scoped_action_workspace_v1'||!is_string($workspace['scope']??null)||!hash_equals($scope,$workspace['scope'])||!is_int($workspace['revision']??null)||$workspace['revision']<0||!is_array($workspace['records']??null))throw new \InvalidArgumentException('Workspace scope or shape mismatch');
 }
}
