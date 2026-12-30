<?php
declare(strict_types=1);
use AIVisiory\Finance\{OfflineJobRecovery,SpendingLimit};
use AIVisiory\ServiceWorkbench\StagingFiles;
require_once __DIR__.'/../src/Finance/OfflineJobRecovery.php';
require_once __DIR__.'/../src/Finance/SpendingLimit.php';
require_once __DIR__.'/../src/ServiceWorkbench/StagingFiles.php';
function guardLaunch(bool $ok):void{if(!$ok)throw new RuntimeException('GUARD_FAILED');}
foreach(['FAILED','REJECTED'] as $failed){
 foreach(['RESERVED','RUNNING'] as $state)guardLaunch(OfflineJobRecovery::decide($failed,$state)==='RELEASE_FAILED_JOB');
 guardLaunch(OfflineJobRecovery::decide($failed,'CHARGED')==='ALREADY_CHARGED');
 guardLaunch(OfflineJobRecovery::decide($failed,'CANCELLED')==='ALREADY_RELEASED');
}
guardLaunch(OfflineJobRecovery::decide('RUNNING','RUNNING')==='MANUAL_REVIEW');
guardLaunch(SpendingLimit::cents('0')===0&&SpendingLimit::cents('')===null&&SpendingLimit::cents('12,05')===1205);
foreach(['1e3','-1','0.001','1000000.01'] as $bad){
 try{SpendingLimit::cents($bad);throw new RuntimeException('Invalid limit accepted');}
 catch(InvalidArgumentException $e){guardLaunch($e->getMessage()==='INVALID_LIMIT');}
}
$dir=sys_get_temp_dir().'/aiv-launch-'.bin2hex(random_bytes(12));
if(!mkdir($dir,0700))throw new RuntimeException('TEMP');
$lock=$dir.'/allocation.lock';$old=$dir.'/source-'.bin2hex(random_bytes(16)).'.csv';
$busy=$dir.'/source-'.bin2hex(random_bytes(16)).'.json';$new=$dir.'/attempt-'.bin2hex(random_bytes(32));
$held=$gate=null;
try{
 foreach([$old,$busy,$new,$lock] as $path){file_put_contents($path,'demo');chmod($path,0600);}
 touch($old,time()-7200);touch($busy,time()-7200);
 $gate=fopen($lock,'rb');$held=fopen($busy,'rb');
 guardLaunch(flock($gate,LOCK_EX)&&flock($held,LOCK_EX));
 StagingFiles::reclaim($dir);
 guardLaunch(!is_file($old)&&is_file($busy)&&is_file($new));
 fclose($held);StagingFiles::reclaim($dir);guardLaunch(!is_file($busy)&&is_file($new));
}finally{
 foreach([$held,$gate] as $h)if(is_resource($h))fclose($h);
 foreach([$old,$busy,$new,$lock] as $path)if(is_file($path))unlink($path);
 rmdir($dir);
}
echo "PASS failed job release policy, uncertain status, monthly limit and locked upload cleanup\n";
