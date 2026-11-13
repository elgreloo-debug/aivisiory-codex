<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineWorkerLimits.php';require_once __DIR__.'/../src/Services/ProcessDeadline.php';
use AIVisiory\Services\{OfflineWorkerLimits as L,ProcessDeadline as D};
$n=0;$before=getenv('AIVISIORY_PILOT_LIMITS');$probe=__DIR__.'/fixtures/worker_limits_probe_20261113.php';
function owc(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
try{
 putenv('AIVISIORY_PILOT_LIMITS=NO');foreach([1,60,300,3600] as $seconds)owc(L::seconds($seconds)===$seconds,'off preserves requested timeout');$off=L::command($probe,['memory']);owc($off===[PHP_BINARY,$probe,'memory'],'off command unchanged');
 putenv('AIVISIORY_PILOT_LIMITS=YES');foreach([1=>1,60=>60,300=>300,301=>300,3600=>300] as $requested=>$expected)owc(L::seconds($requested)===$expected,'pilot exact deadline bound');
 foreach([0,-1,3601] as $bad)try{L::seconds($bad);throw new LogicException('bad deadline accepted');}catch(InvalidArgumentException $e){owc($e->getMessage()==='INVALID_PROCESS_LIMIT','invalid deadline rejected');}
 $r=D::run(L::command($probe,['memory']),2);owc($r['stop_confirmed']&&!$r['timed_out']&&$r['exit_code']===0&&$r['stdout']==='256M','actual PHP child receives heap limit');
 $r=D::run(L::command($probe,['allocate']),5);owc($r['stop_confirmed']&&!$r['timed_out']&&$r['exit_code']!==0,'allocation fails and child really exits');owc(str_contains($r['stderr'],'Allowed memory size'),'failure is actual PHP heap limit, not synthetic error');
 $start=microtime(true);$r=D::run(L::command($probe,['flood']),1);owc($r['timed_out']&&$r['stop_confirmed'],'noisy process deadline confirms stop');owc(microtime(true)-$start<7,'noisy child cannot starve supervisor timer');owc(strlen($r['stdout'])===65536&&strlen($r['stderr'])===65536,'both outputs retained within exact 64KiB bound');
 try{L::command($probe,[null]);throw new LogicException('bad args accepted');}catch(InvalidArgumentException $e){owc($e->getMessage()==='INVALID_WORKER_ARGUMENT','invalid server args rejected');}
 putenv('AIVISIORY_PILOT_LIMITS=broken');try{L::seconds(60);throw new LogicException('bad config accepted');}catch(RuntimeException $e){owc($e->getMessage()==='PILOT_LIMITS_CONFIGURATION','invalid flag fails closed');}
}finally{$before===false?putenv('AIVISIORY_PILOT_LIMITS'):putenv('AIVISIORY_PILOT_LIMITS='.$before);}
echo json_encode(['status'=>'PASS','checks'=>$n,'parent_peak_bytes'=>memory_get_peak_usage(true),'scope'=>'Real PHP child256M heap/300MiB allocation failure, noisy-worker kill/64KiB outputs, selected deadline and default-off; not RSS/CPU/container or provider cancellation']).PHP_EOL;
