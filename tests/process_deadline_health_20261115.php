<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/ProcessDeadline.php';
use AIVisiory\Services\ProcessDeadline as D;
$n=0;function dh(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$loop=[PHP_BINARY,'-r','while(true)usleep(10000);'];
foreach([static fn()=>false,static function(){throw new RuntimeException('PRIVATE_DEPENDENCY_DETAIL');}] as $probe){
 $start=hrtime(true);$r=D::run($loop,10,'',$probe);
 dh($r['guard_failed']&&$r['stop_confirmed']&&!$r['timed_out'],'dependency stop confirmed');
 dh((hrtime(true)-$start)/1e9<4,'probe failure does not wait full deadline');
 dh(!str_contains(json_encode($r),'PRIVATE_DEPENDENCY_DETAIL'),'probe exception sanitized');
}
$calls=0;$r=D::run($loop,10,'',static function()use(&$calls){return ++$calls<2;});
dh($calls===2&&$r['guard_failed']&&$r['stop_confirmed'],'periodic probe failure');
$r=D::run([PHP_BINARY,'-r','echo "ok";'],2,'',static fn()=>true);
dh($r['stdout']==='ok'&&!$r['guard_failed']&&!$r['timed_out']&&$r['stop_confirmed'],'healthy normal result');
$r=D::run($loop,1,'',static fn()=>true);
dh(!$r['guard_failed']&&$r['timed_out']&&$r['stop_confirmed'],'healthy probe preserves deadline');
$start=hrtime(true);$r=D::run($loop,15,'',static function()use($loop):bool{$probe=D::run($loop,1);return $probe['stop_confirmed']&&!$probe['timed_out'];});
dh($r['guard_failed']&&$r['stop_confirmed']&&!$r['timed_out'],'hung probe has its own process deadline');
dh((hrtime(true)-$start)/1e9<5,'hung probe cannot consume full work deadline');
$r=D::run([PHP_BINARY,'-r','usleep(30000);echo "completed";fwrite(STDERR,"final-error");'],3,'',static function(){usleep(150000);return false;});
dh(!$r['guard_failed']&&$r['stop_confirmed']&&$r['exit_code']===0&&$r['stdout']==='completed'&&$r['stderr']==='final-error','completion during probe wins dependency race');
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Real local child termination and periodic trusted health probe;not process-tree/OS fencing']).PHP_EOL;
