<?php
declare(strict_types=1);
use AIVisiory\Infrastructure\Db;
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{OfflineJobCancellation as Cancel,OfflineJobStop as Stop,OfflineJobQueue as Queue,
    OfflineJobResultStore as Results,JobSupervisor as Supervisor,OfflineWorkerLimits as Limits,
    MySqlOfflineJobRepository as Jobs};

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
putenv('AIVISIORY_PILOT_LIMITS=YES');
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
require_once __DIR__.'/../support/ServiceCases32.php';

function checkJob32(bool $ok,string $why):void{
    if(!$ok)throw new RuntimeException($why);
}
function rejectJob32(callable $call,string $reason):void{
    try{$call();}catch(Throwable $e){if($e->getMessage()===$reason)return;throw $e;}
    throw new RuntimeException("Expected $reason");
}
// A controlled child exercises the real supervisor with its own connection.
if(($argv[1]??'')==='--child'){
    $db=Db::connect();
    echo 'AIVISIORY_CHILD_DB '.$db->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";
    flush();
    $u=(int)$argv[2];$p=(int)$argv[3];$job=$argv[4];
    checkJob32(ini_get('memory_limit')==='256M','child memory');
    rejectJob32(fn()=>Queue::claim($db,$u,$p,$argv[5]),'PROJECT_ACTIVE_LIMIT');
    rejectJob32(fn()=>Cancel::cancel($db,$u,$p,$job),'JOB_NOT_CANCELLABLE');
    $input=Queue::readInput($db,$u,$p,$job);
    JobBridge::execute(Jobs::read($db,$u,$p,$job),$input,$p);
    if($argv[6]==='stop'){
        Stop::request($db,$u,$p,$job);
    }else{
        $db->beginTransaction();
        $db->prepare('UPDATE service_runs SET issues=issues+1 WHERE project_id=? AND user_id=? AND id=?')
            ->execute([$p,$u,$input['report_id']]);
        if($argv[6]==='crash')exit(37);
        if($argv[6]==='memory'){str_repeat('x',257*1024*1024);exit(39);}
    }
    sleep(20);
    exit(38);
}
checkJob32(Limits::seconds(3600)===300,'deadline');
$errors=[];
foreach(cases32() as $name=>$data){
    $f=new LargeDatasetFixture();
    $db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];
    $id=explode('/',$name)[0];
    try{
        $url='https://example.org/page';
        $db->prepare('UPDATE projects SET hostname=? WHERE id=? AND tenant_id=?')->execute(['example.org',$p,$t]);
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);
        $urlId=(int)$db->lastInsertId();
        if(in_array($id,['reports','seo_copilot','fix_verification'],true))
            $data['report_id']=Store::save($db,$t,$u,$p,'page_seo',cases32()['page_seo/base'],bin2hex(random_bytes(16)),'en',$urlId)['report_id'];
        $save=fn()=>Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$urlId)['report_id'];
        $prepare=fn(int $rid)=>JobBridge::prepare($db,$t,$u,$p,$rid,$data);
        $first=$save();$second=$save();$third=$save();
        $a=$prepare($first)['job_id'];
        $b=$prepare($second)['job_id'];
        rejectJob32(fn()=>$prepare($third),'PROJECT_QUEUE_LIMIT');
        checkJob32(!$db->inTransaction()&&$prepare($first)['job_id']===$a,'full queue replay');
        $cancel=Cancel::cancel($db,$u,$p,$a);
        checkJob32($cancel['job']['status']==='REJECTED'&&Cancel::cancel($db,$u,$p,$a)['job']===$cancel['job']
            &&Results::read($db,$u,$p,$a)===null,'cancel');
        rejectJob32(fn()=>Queue::claim($db,$u,$p,$a),'JOB_NOT_CLAIMABLE');
        $next=$prepare($third)['job_id'];
        foreach(['stop','crash','memory','timeout'] as $fault){
            $before=Store::get($db,$t,$u,$p,$second);
            $issues=$db->prepare('SELECT issues FROM service_runs WHERE project_id=? AND id=? FOR UPDATE NOWAIT');
            $issues->execute([$p,$second]);$old=$issues->fetchColumn();
            $command=Limits::command(__FILE__,['--child',(string)$u,(string)$p,$b,$next,$fault]);
            $run=Supervisor::runWithTrustedCommand($db,$u,$p,$b,$fault==='timeout'?1:8,$command,true);
            $record=Jobs::read($db,$u,$p,$b);
            checkJob32($run['stop_confirmed']&&$run['status']==='FAILED'&&$run['timed_out']===($fault==='timeout')
                &&($fault!=='stop'||($record['stop_state']??null)==='CONFIRMED')
                &&($fault!=='memory'||$run['exit_code']===255)
                &&($fault!=='crash'||$run['exit_code']===37),$fault.' '.json_encode($run));
            $issues->execute([$p,$second]);
            checkJob32($issues->fetchColumn()===$old&&Store::get($db,$t,$u,$p,$second)===$before
                &&Results::read($db,$u,$p,$b)===null&&$prepare($second)['status']==='FAILED','rollback');
            rejectJob32(fn()=>Queue::claim($db,$u,$p,$b),'JOB_NOT_CLAIMABLE');
            if($fault!=='timeout'){$second=$save();$b=$prepare($second)['job_id'];}
        }
        $run=Supervisor::run($db,$u,$p,$next,10);
        checkJob32($run['status']==='SUCCEEDED'&&$run['stop_confirmed'],'new attempt');
        // Simulate a lost response by resuming with a fresh database session.
        $reader=Db::connect();
        $replay=JobBridge::prepare($reader,$t,$u,$p,$third,$data);
        checkJob32($replay['status']==='SUCCEEDED'&&$replay['job_id']===$next
            &&Results::read($reader,$u,$p,$next)['service']===$id,'reconnect');
        rejectJob32(fn()=>Cancel::cancel($reader,$u,$p,$next),'JOB_NOT_CANCELLABLE');
        rejectJob32(fn()=>Queue::claim($reader,$u,$p,$next),'JOB_NOT_CLAIMABLE');
        foreach(['offline_analysis_jobs'=>6,'offline_analysis_job_results'=>1,'offline_job_billing_links'=>0] as $table=>$count){
            $q=$reader->prepare("SELECT COUNT(*) FROM $table WHERE user_id=?");
            $q->execute([$u]);checkJob32((int)$q->fetchColumn()===$count,$table);
        }
        echo "PASS resilience $name\n";
    }catch(Throwable $e){
        $errors[]=$name;
        echo "FAIL $name ".$e->getMessage().' '.basename($e->getFile()).':'.$e->getLine()."\n";
        if(count($errors)>=3)break;
    }finally{
        if($db->inTransaction())$db->rollBack();
        foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs',
            'offline_analysis_jobs','service_alerts','service_monitor_rules','service_runs','project_urls'] as $table)
            $db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
        $f->cleanup();
    }
}
exit($errors?1:0);
