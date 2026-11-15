<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/ScheduleHealth.php';
use AIVisiory\Operations\ScheduleHealth as H;
$now=200000;$tasks=['health'=>['enabled'=>true,'interval_seconds'=>60],'backup'=>['enabled'=>true,'interval_seconds'=>86400],'import_retention'=>['enabled'=>true,'interval_seconds'=>3600]];$state=['version'=>1,'tasks'=>[]];foreach($tasks as $id=>$t)$state['tasks'][$id]=['state'=>'SUCCEEDED','completed_at'=>$now,'result'=>['requires_attention'=>false]];$n=0;
function sh(bool $v):void{global $n;if(!$v)throw new RuntimeException('health '.$n);$n++;}
sh(H::ready($state,$tasks,$now));
foreach(['FAILED','NEEDS_REVIEW','CORRUPT'] as $status)foreach(array_keys($tasks) as $id){$s=$state;$s['tasks'][$id]['state']=$status;sh(!H::ready($s,$tasks,$now));}
foreach(['backup','import_retention'] as $id){$s=$state;unset($s['tasks'][$id]);sh(!H::ready($s,$tasks,$now));$s=$state;$s['tasks'][$id]['result']['requires_attention']=true;sh(!H::ready($s,$tasks,$now));$s=$state;$s['tasks'][$id]['notification']['error']='LOCAL_ALERT_WRITE_FAILED';sh(!H::ready($s,$tasks,$now));}
$s=$state;$s['tasks']['health']['completed_at']=$now-180;sh(!H::ready($s,$tasks,$now));$s['tasks']['health']['completed_at']=$now-179;sh(H::ready($s,$tasks,$now));
$s=$state;$s['tasks']['backup']['completed_at']=$now-90001;sh(!H::ready($s,$tasks,$now));$s['tasks']['backup']['completed_at']=$now-90000;sh(H::ready($s,$tasks,$now));
$s=$state;$s['tasks']['backup']=['state'=>'RUNNING','started_at'=>$now];sh(H::ready($s,$tasks,$now));$s['tasks']['backup']['started_at']=$now+6;sh(!H::ready($s,$tasks,$now));
$s=$state;$s['tasks']['backup']['state']='FAILED';$disabled=$tasks;$disabled['backup']['enabled']=false;sh(H::ready($s,$disabled,$now));
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Failed/missing/uncertain enabled tasks,notification failure,stale/future timestamps;disabled task excluded']).PHP_EOL;
