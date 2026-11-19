<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/PrivateOperationsPath.php';require_once __DIR__.'/LocalSchedule.php';
final class OperationsConfig {
 public static function load(string $path):array{
  PrivateOperationsPath::file($path,true);if(filesize($path)>65536)throw new \InvalidArgumentException('INVALID_SCHEDULE_CONFIG');$c=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
  $allowed=['version','state_file','tasks','alert_directory','backup_directory','backup_key_file','backup_keep','backup_format','import_retention_days'];
  if(!is_array($c)||array_is_list($c)||array_diff(array_keys($c),$allowed)||($c['version']??null)!==1||!is_array($c['tasks']??null)||!is_string($c['state_file']??null))throw new \InvalidArgumentException('INVALID_SCHEDULE_CONFIG');
  $tasks=LocalSchedule::validateTasks($c['tasks']);$c['state_file']=PrivateOperationsPath::file($c['state_file']);PrivateOperationsPath::file($c['state_file'].'.lock');if(is_file($c['state_file'])&&filesize($c['state_file'])>1048576)throw new \InvalidArgumentException('INVALID_SCHEDULE_STATE');
  if(in_array($path,[$c['state_file'],$c['state_file'].'.lock'],true))throw new \InvalidArgumentException('OPERATIONS_PATH_COLLISION');
  if(!in_array($c['backup_format']??'legacy',['legacy','stream-v1'],true))throw new \InvalidArgumentException('INVALID_BACKUP_FORMAT');
  foreach(['backup_keep'=>[1,365],'import_retention_days'=>[1,3650]] as $field=>[$lo,$hi])if(isset($c[$field])&&(!is_int($c[$field])||$c[$field]<$lo||$c[$field]>$hi))throw new \InvalidArgumentException('INVALID_SCHEDULE_LIMIT');
  if(array_filter($tasks,static fn($t)=>$t['enabled'])){
   if(!is_string($c['alert_directory']??null))throw new \InvalidArgumentException('PRIVATE_ALERT_DIRECTORY_REQUIRED');$c['alert_directory']=PrivateOperationsPath::directory($c['alert_directory'],true);if(str_starts_with($c['state_file'],$c['alert_directory'].'/')||str_starts_with($path,$c['alert_directory'].'/'))throw new \InvalidArgumentException('OPERATIONS_PATH_COLLISION');if(is_dir($c['alert_directory']))foreach(['tick.lock','last.sha256','last.tmp','alerts.jsonl','alerts.previous.jsonl','backup-alert.lock','backup-alert-state.json','backup-alerts.jsonl','backup-alerts.previous.jsonl'] as $file)PrivateOperationsPath::file($c['alert_directory'].'/'.$file);
  }
  if(($tasks['backup']['enabled']??false)===true){
   if(!is_string($c['backup_directory']??null)||!is_string($c['backup_key_file']??null))throw new \InvalidArgumentException('PRIVATE_BACKUP_DIRECTORY_REQUIRED');
   $c['backup_directory']=PrivateOperationsPath::directory($c['backup_directory'],true);$c['backup_key_file']=PrivateOperationsPath::file($c['backup_key_file'],true);
   if(in_array($c['backup_key_file'],[$path,$c['state_file'],$c['state_file'].'.lock'],true)||str_starts_with($c['backup_key_file'],$c['backup_directory'].'/')||str_starts_with($c['backup_key_file'],($c['alert_directory']??'').'/')||str_starts_with($c['state_file'],$c['backup_directory'].'/')||str_starts_with($path,$c['backup_directory'].'/')||$c['backup_directory']===($c['alert_directory']??null))throw new \InvalidArgumentException('OPERATIONS_PATH_COLLISION');
   if(is_dir($c['backup_directory']))foreach(['rotation.lock','stream-rotation.lock'] as $file)PrivateOperationsPath::file($c['backup_directory'].'/'.$file);
   if(filesize($c['backup_key_file'])>256||strlen((string)base64_decode(trim(file_get_contents($c['backup_key_file'])),true))!==32)throw new \InvalidArgumentException('BACKUP_KEY_REQUIRED');
   if(($c['backup_format']??'legacy')==='stream-v1'&&!function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push'))throw new \RuntimeException('SODIUM_SECRETSTREAM_REQUIRED');
  }
  return $c;
 }
}
