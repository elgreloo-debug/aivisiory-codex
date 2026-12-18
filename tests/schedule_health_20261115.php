<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/ScheduleHealth.php';
use AIVisiory\Operations\ScheduleHealth as H;
$now=200000;$tasks=['health'=>['enabled'=>true,'interval_seconds'=>60],'backup'=>['enabled'=>true,'interval_seconds'=>86400],'import_retention'=>['enabled'=>true,'interval_seconds'=>3600]];$state=['version'=>1,'tasks'=>[]];foreach($tasks as $id=>$t)$state['tasks'][$id]=['state'=>'SUCCEEDED','completed_at'=>$now,'result'=>['requires_attention'=>false]];$n=0;
$state["tasks"]["backup"]["result"]["verified"]=true;
function sh(bool $v):void{global $n;if(!$v)throw new RuntimeException('health '.$n);$n++;}
sh(H::ready($state,$tasks,$now));
foreach(['FAILED','NEEDS_REVIEW','CORRUPT'] as $status)foreach(array_keys($tasks) as $id){$s=$state;$s['tasks'][$id]['state']=$status;sh(!H::ready($s,$tasks,$now));}
foreach(['backup','import_retention'] as $id){$s=$state;unset($s['tasks'][$id]);sh(!H::ready($s,$tasks,$now));$s=$state;$s['tasks'][$id]['result']['requires_attention']=true;sh(!H::ready($s,$tasks,$now));$s=$state;$s['tasks'][$id]['notification']['error']='LOCAL_ALERT_WRITE_FAILED';sh(!H::ready($s,$tasks,$now));}
$s=$state;$s['tasks']['health']['completed_at']=$now-180;sh(!H::ready($s,$tasks,$now));$s['tasks']['health']['completed_at']=$now-179;sh(H::ready($s,$tasks,$now));
$s=$state;$s['tasks']['backup']['completed_at']=$now-86401;sh(!H::ready($s,$tasks,$now));$s['tasks']['backup']['completed_at']=$now-86400;sh(H::ready($s,$tasks,$now));
$s=$state;$s["tasks"]["backup"]=["state"=>"RUNNING","started_at"=>$now];sh(!H::ready($s,$tasks,$now));
foreach([86400,86401,-1] as $age){$s["tasks"]["backup"]["last_verified_at"]=$now-$age;sh(H::ready($s,$tasks,$now)===($age===86400));}
foreach([false,null,1,"true"] as $value){$s=$state;$s["tasks"]["backup"]["result"]["verified"]=$value;sh(!H::ready($s,$tasks,$now));}
$s=$state;$s['tasks']['backup']['state']='FAILED';$disabled=$tasks;$disabled['backup']['enabled']=false;sh(H::ready($s,$disabled,$now));
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Failed/missing/uncertain enabled tasks,notification failure,stale/future timestamps;disabled task excluded']).PHP_EOL;

$dir=sys_get_temp_dir().'/schedule-clock-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
$file=$dir.'/state';
$list=[];
unset($tasks["import_retention"]);
foreach($tasks as $id=>$task)$list[]=['id'=>$id]+$task;
try{
 foreach([0,86400,172801] as $offset){
  $clock=$now+$offset;
  $observed=null;
  $result=AIVisiory\Operations\LocalSchedule::tick($file,$list,static function($id)use(&$observed,$file,$tasks,$clock){
   if($id==='backup'){
    $inFlight=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
    $observed=H::ready($inFlight,$tasks,$clock);
   }
   return ['verified'=>true];
  },$clock);
  sh($observed===($offset===86400));
  sh(H::ready(json_decode(file_get_contents($file),true),$tasks,$clock));
 }
 echo "PASS first, on-time and overdue in-flight backup readiness\n";
}finally{
 foreach(glob($dir.'/*') as $path)unlink($path);
 rmdir($dir);
}
