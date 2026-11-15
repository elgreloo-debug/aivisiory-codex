<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/LocalAnalysis/SynchronousAnalysisGate.php';require_once __DIR__.'/../../src/ServiceWorkbench/Text.php';
use AIVisiory\LocalAnalysis\SynchronousAnalysisGate as G;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
if(($argv[1]??'')==='--hold'){$db=AIVisiory\Infrastructure\Db::connect();$name=G::acquire($db,(int)$argv[2],(int)$argv[3],(int)$argv[4]);echo "HELD\n";flush();fgets(STDIN);G::release($db,$name);exit;}
$f=new LargeDatasetFixture();$db=$f->db;$peer=AIVisiory\Infrastructure\Db::connect();$old=getenv('AIVISIORY_PILOT_LIMITS');$n=0;$held=null;$peerHeld=null;$child=null;$pipes=[];
function sg(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function sgFail(callable $fn,string $code):void{try{$fn();throw new LogicException('ACCEPTED');}catch(Throwable $e){sg($e->getMessage()===$code,'expected '.$code.' actual '.$e->getMessage());}}
try{
 foreach([['GET','service',[]],['POST','network',[]],['POST','service',['groq_action'=>'job_confirm']],['POST','service',['groq_action'=>'job_status']],['POST','service',['groq_action'=>'prepare']],['POST','service',['monitor_action'=>'toggle']]] as [$m,$k,$r])sg(!G::applies($m,$k,$r),'read/control excluded');
 foreach([['local',[]],['page_set',[]],['service',[]],['service',['groq_action'=>'import']],['service',['groq_action'=>'import','monitor_action'=>'toggle']]] as [$k,$r])sg(G::applies('POST',$k,$r),'analysis protected');
 foreach([
  ['service',['compare_baseline'=>1]],['service',['compare_baseline'=>1,'format'=>'pdf']],
  ['service',['report_id'=>1,'format'=>'pdf']],['service',['report_id'=>1,'format'=>'csv']],
  ['page_set',['report_id'=>1,'format'=>'pdf']]
 ] as [$k,$r])sg(G::applies('GET',$k,$r),'heavy GET protected');
 foreach([
  ['service',['report_id'=>1]],['service',['format'=>'pdf']],
  ['service',['report_id'=>1,'format'=>'json']],['page_set',['report_id'=>1,'format'=>'csv']],
  ['local',['report_id'=>1,'format'=>'pdf']],['network',['report_id'=>1,'format'=>'pdf']],
  ['service',['groq_action'=>'job_status','compare_baseline'=>1,'format'=>'pdf']],
  ['service',['monitor_action'=>'status','report_id'=>1,'format'=>'csv']]
 ] as [$k,$r])sg(!G::applies('GET',$k,$r),'ordinary GET/control excluded');
 sg(!G::applies('HEAD','service',['report_id'=>1,'format'=>'pdf']),'unsupported method excluded');
 putenv('AIVISIORY_PILOT_LIMITS=YES');$held=G::acquire($db,$f->tenant,$f->user,$f->projects[0]);sg(is_string($held)&&strlen($held)<=64&&!$db->inTransaction(),'lock without transaction');
 sgFail(fn()=>G::acquire($db,$f->tenant,$f->user,$f->projects[0]),'SYNCHRONOUS_ADMISSION_REENTRANT');
 $start=hrtime(true);sgFail(fn()=>G::acquire($peer,$f->tenant,$f->other,$f->projects[0]),'SYNCHRONOUS_ANALYSIS_BUSY');sg((hrtime(true)-$start)/1e9<1,'other user refused immediately');
 sgFail(fn()=>G::acquire($peer,$f->tenant+999999,$f->other,$f->projects[0]),'FORBIDDEN');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$f->projects[0],$f->other]);sgFail(fn()=>G::acquire($peer,$f->tenant,$f->other,$f->projects[0]),'FORBIDDEN');$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$f->projects[0],$f->other]);
 $peerHeld=G::acquire($peer,$f->tenant,$f->other,$f->projects[1]);sg(is_string($peerHeld),'another project progresses');G::release($peer,$peerHeld);$peerHeld=null;
 $peer->beginTransaction();sgFail(fn()=>G::acquire($peer,$f->tenant,$f->user,$f->projects[0]),'SYNC_ADMISSION_REQUIRES_NO_TRANSACTION');sg($peer->inTransaction(),'caller transaction preserved');$peer->rollBack();
 putenv('AIVISIORY_PILOT_LIMITS=NO');sg(G::acquire($peer,$f->tenant,$f->user,$f->projects[0])===null,'off retains legacy');putenv('AIVISIORY_PILOT_LIMITS=YES');G::release($db,$held);$held=null;$peerHeld=G::acquire($peer,$f->tenant,$f->other,$f->projects[0]);sg(is_string($peerHeld),'slot reusable after release');G::release($peer,$peerHeld);$peerHeld=null;
 $child=proc_open([PHP_BINARY,'-d','zend.exception_ignore_args=1',__FILE__,'--hold',(string)$f->tenant,(string)$f->user,(string)$f->projects[0]],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($child))throw new RuntimeException('SPAWN');stream_set_timeout($pipes[1],10);sg(trim((string)fgets($pipes[1]))==='HELD','independent process holds slot');sgFail(fn()=>G::acquire($peer,$f->tenant,$f->user,$f->projects[0]),'SYNCHRONOUS_ANALYSIS_BUSY');proc_terminate($child,9);foreach($pipes as $p)fclose($p);proc_close($child);$child=null;$pipes=[];
 for($i=0;$i<20;$i++){try{$peerHeld=G::acquire($peer,$f->tenant,$f->user,$f->projects[0]);break;}catch(RuntimeException $e){if($e->getMessage()!=='SYNCHRONOUS_ANALYSIS_BUSY')throw $e;usleep(50000);}}sg(is_string($peerHeld),'connection death releases gate');G::release($peer,$peerHeld);$peerHeld=null;
 foreach(['en','ru','uk','ua'] as $lang){$t=AIVisiory\ServiceWorkbench\Text::errors($lang);sg(isset($t['analysis_busy'])&&trim($t['analysis_busy'])!==''&&!str_contains($t['analysis_busy'],'SYNCHRONOUS_'),'localized message');sg(array_keys($t)===array_keys(AIVisiory\ServiceWorkbench\Text::errors('en')),'locale key parity');}
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Disposable MySQL;cross-user immediate busy,ACL-before-busy,reentrant/nested safeguards,other-project progress,off policy,process death and localization;separate from queue budget']).PHP_EOL;
}finally{if($child){proc_terminate($child,9);foreach($pipes as $p)if(is_resource($p))fclose($p);proc_close($child);}if($db->inTransaction())$db->rollBack();if($peer->inTransaction())$peer->rollBack();G::release($db,$held);G::release($peer,$peerHeld);$f->cleanup();$old===false?putenv('AIVISIORY_PILOT_LIMITS'):putenv('AIVISIORY_PILOT_LIMITS='.$old);}
