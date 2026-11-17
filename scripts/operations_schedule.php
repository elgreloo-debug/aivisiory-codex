<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/ServiceWorkbench/BatchImport.php';require_once __DIR__.'/../src/Operations/StreamBackupRotation.php';require_once __DIR__.'/../src/Operations/OperationsConfig.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Operations/DiskHealth.php';require_once __DIR__.'/../src/Operations/LocalSchedule.php';require_once __DIR__.'/../src/Operations/BackupRotation.php';require_once __DIR__.'/../src/Services/QueueHealth.php';require_once __DIR__.'/../src/Operations/AlertSpool.php';
$args=array_slice($argv,1);$loop=in_array('--loop',$args,true);$check=in_array('--check',$args,true);$paths=array_values(array_filter($args,fn($v)=>str_starts_with($v,'--config=')));
if((int)$loop+(int)$check+(int)in_array('--once',$args,true)!==1||count($paths)!==1||array_filter($args,fn($v)=>!in_array($v,['--loop','--check','--once'],true)&&!str_starts_with($v,'--config='))){fwrite(STDERR,"Usage: php scripts/operations_schedule.php --config=PRIVATE_JSON --check|--once|--loop\n");exit(2);}
try{
 $config=AIVisiory\Operations\OperationsConfig::load(substr($paths[0],9));
 if($check){echo "SCHEDULE_CONFIG_PARSED; tasks remain disabled until explicit activation\n";exit;}
 if(getenv('AIVISIORY_OPERATIONS_SCHEDULE_ENABLED')!=='YES')throw new RuntimeException('SCHEDULE_NOT_ENABLED');
 $execute=static function(string $id)use($config):array{
  // Each due task gets a fresh connection; never replay a failed task in this callback.
  try{$db=AIVisiory\Infrastructure\Db::connect();}catch(Throwable $e){throw new RuntimeException('BACKUP_CONNECTION_FAILED');}
  if($id==='health'){$health=AIVisiory\Services\QueueHealth::inspect($db);$paths=['application'=>dirname(__DIR__)];if(isset($config['backup_directory']))$paths['backup']=$config['backup_directory'];$health['disk']=AIVisiory\Operations\DiskHealth::inspect($paths);$health['requires_attention']=$health['requires_attention']||$health['disk']['requires_attention'];$alert=AIVisiory\Operations\AlertSpool::record($config['alert_directory'],$health);return ['requires_attention'=>$health['requires_attention'],'alert_emitted'=>$alert['emitted'],'disk'=>$health['disk']];}
  if($id==='import_retention')return AIVisiory\ServiceWorkbench\BatchImport::retentionPreview($db,$config['import_retention_days']??30);
  $file=$config['backup_key_file']??null;if(!is_string($file)||is_link($file)||!is_file($file)||(fileperms($file)&0077)!==0)throw new RuntimeException('PRIVATE_BACKUP_KEY_REQUIRED');$key=base64_decode(trim((string)file_get_contents($file)),true);if(!is_string($key)||strlen($key)!==32)throw new RuntimeException('BACKUP_KEY_REQUIRED');
  if(($config['backup_format']??'legacy')==='stream-v1')return AIVisiory\Operations\StreamBackupRotation::run($db,$config['backup_directory'],$key,$config['backup_keep']??7);
  return AIVisiory\Operations\BackupRotation::run($db,$config['backup_directory'],$key,$config['backup_keep']??7);
 };
 $observe=static function(string $id,array $entry)use($config):?array{
  if($id==='backup')return AIVisiory\Operations\BackupAlert::record($config['alert_directory'],$entry);
  if($id==='health'&&($entry['state']??null)!=='SUCCEEDED')return AIVisiory\Operations\AlertSpool::record($config['alert_directory'],['requires_attention'=>true,'scheduler_health'=>$entry['state']??'UNKNOWN']);
  return null;
 };
 do{$result=AIVisiory\Operations\LocalSchedule::tick($config['state_file'],$config['tasks'],$execute,time(),$observe);echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;if(!$loop)exit($result['state']==='ATTENTION'?1:0);sleep(10);}while(true);
}catch(Throwable $e){if(isset($config)&&!$check&&array_filter($config['tasks'],static fn($t)=>$t['id']==='backup'&&$t['enabled'])){try{AIVisiory\Operations\BackupAlert::record($config['alert_directory'],['state'=>'FAILED','error'=>AIVisiory\Operations\BackupAlert::safeCode($e->getMessage())]);}catch(Throwable $ignored){}}$code=preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'SCHEDULE_UNAVAILABLE';fwrite(STDERR,$code.PHP_EOL);exit(2);}
