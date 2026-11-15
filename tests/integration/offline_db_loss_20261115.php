<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\Services\{JobSupervisor as S,MySqlOfflineJobRepository as R,OfflineJobLifecycle as L,OfflineJobQueue as Q};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$old=getenv('AIVISIORY_PILOT_LIMITS');$n=0;
function dbLossCheck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
try{
 putenv('AIVISIORY_PILOT_LIMITS=YES');
 $make=function()use($db,$f){$job='db-loss-'.bin2hex(random_bytes(8));R::create($db,$f->user,$f->projects[0],L::create($job,'metadata'));Q::enqueue($db,$f->user,$f->projects[0],$job,['synthetic'=>true]);return $job;};
 $parent=AIVisiory\Infrastructure\Db::connect();$id=(int)$parent->query('SELECT CONNECTION_ID()')->fetchColumn();$job=$make();
 $body='require '.var_export(realpath(__DIR__.'/../../src/Db.php'),true).';$db=AIVisiory\\Infrastructure\\Db::connect();$q=$db->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID=? AND DB=DATABASE() AND USER=SUBSTRING_INDEX(CURRENT_USER(),\'@\',1)");$q->execute(['.$id.']);if((int)$q->fetchColumn()!==1)exit(3);$db->exec("KILL CONNECTION '.$id.'");echo "OWN_TEST_CONNECTION_KILLED";while(true)usleep(10000);';
 $start=hrtime(true);$out=S::runWithTrustedCommand($parent,$f->user,$f->projects[0],$job,15,[PHP_BINARY,'-r',$body]);
 dbLossCheck($out['status']==='RUNNING'&&$out['stop_confirmed']&&$out['recovery']==='MANUAL_REVIEW'&&$out['reason']==='DEPENDENCY_UNAVAILABLE','DB loss stops child but preserves review hold');
 dbLossCheck((hrtime(true)-$start)/1e9<8,'DB loss handled before full deadline');
 dbLossCheck(R::read($db,$f->user,$f->projects[0],$job)['status']==='RUNNING','durable state not rewritten via new connection');
 $q=$db->prepare('SELECT COUNT(*) FROM offline_job_billing_links WHERE project_id=?');$q->execute([$f->projects[0]]);dbLossCheck((int)$q->fetchColumn()===0,'no financial operation created');
 // Only this synthetic, confirmed-stopped child is reconciled by the test cleanup.
 R::advance($db,$f->user,$f->projects[0],$job,2,'FAILED','TEST_CONFIRMED_CHILD_STOP');
 $parent=AIVisiory\Infrastructure\Db::connect();$job=$make();$out=S::runWithTrustedCommand($parent,$f->user,$f->projects[0],$job,1,[PHP_BINARY,'-r','while(true)usleep(10000);']);
 dbLossCheck($out['status']==='FAILED'&&$out['timed_out']&&$out['stop_confirmed'],'healthy DB preserves deadline failure');
 dbLossCheck(array_slice(R::read($db,$f->user,$f->projects[0],$job)['events'],-1)[0]['error']==='EXECUTION_TIMEOUT','timeout reason persisted');
 $parent=AIVisiory\Infrastructure\Db::connect();$job=$make();
 $childBody='require '.var_export(realpath(__DIR__.'/../../src/Db.php'),true).';$own=AIVisiory\\Infrastructure\\Db::connect();$id=(int)$own->query("SELECT CONNECTION_ID()")->fetchColumn();echo "AIVISIORY_CHILD_DB ".$id."\\n";flush();$killer=AIVisiory\\Infrastructure\\Db::connect();$killer->exec("KILL CONNECTION ".$id);while(true)usleep(10000);';
 $out=S::runWithTrustedCommand($parent,$f->user,$f->projects[0],$job,15,[PHP_BINARY,'-r',$childBody],true);
 dbLossCheck($out['status']==='RUNNING'&&$out['stop_confirmed']&&$out['reason']==='DEPENDENCY_UNAVAILABLE'&&$out['child_connection_reported'],'child connection loss stops computing child');
 dbLossCheck((int)$parent->query('SELECT 1')->fetchColumn()===1,'parent connection remains healthy');
 dbLossCheck(R::read($db,$f->user,$f->projects[0],$job)['status']==='RUNNING','child loss preserves durable review hold');
 R::advance($db,$f->user,$f->projects[0],$job,2,'FAILED','TEST_CONFIRMED_CHILD_STOP');
 $job=$make();$out=S::runWithTrustedCommand($parent,$f->user,$f->projects[0],$job,10,[PHP_BINARY,'-r','while(true)usleep(10000);'],true);
 dbLossCheck($out['status']==='RUNNING'&&$out['stop_confirmed']&&$out['reason']==='DEPENDENCY_UNAVAILABLE'&&!$out['child_connection_reported'],'missing required handshake fails closed');
 R::advance($db,$f->user,$f->projects[0],$job,2,'FAILED','TEST_CONFIRMED_CHILD_STOP');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own disposable MySQL connection killed by trusted child;bounded separate-process probe;confirmed child stop,manual review hold,no automatic retry/settlement;healthy deadline']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$f->projects[0]]);
 $f->cleanup();$old===false?putenv('AIVISIORY_PILOT_LIMITS'):putenv('AIVISIORY_PILOT_LIMITS='.$old);
}
