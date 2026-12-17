<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';
require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
use AIVisiory\ServiceWorkbench\{Store,JobBridge};
use AIVisiory\Services\{JobSupervisor,MySqlOfflineJobRepository as Repo,OfflineJobResultStore as Results,
    OfflineJobStop,OfflineJobCancellation,OfflineWorkerLimits};

if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES' ||
    !str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;')) exit(77);

// Hold the claimed job open deterministically. Recovery below uses the real analysis worker.
if(($argv[1]??'')==='--hold'){
    $db=AIVisiory\Infrastructure\Db::connect();
    echo 'AIVISIORY_CHILD_DB '.$db->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";
    flush();
    if($argv[5]==='stop') OfflineJobStop::request($db,(int)$argv[2],(int)$argv[3],$argv[4]);
    sleep(15);
    exit(3);
}
$n=0;
function recoveryCheck(bool $ok,string $label):void{
    global $n;
    if(!$ok) throw new RuntimeException($label);
    $n++;
}
$f=new LargeDatasetFixture();
$db=$f->db;
$p=$f->projects[0];
$u=$f->user;
$t=$f->tenant;
$cases=[];
try{
    foreach([false,true] as $daily) foreach([false,true] as $imported){
        $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
        if($daily) $data['content_context']=['page_url'=>'https://example.com/article','metric'=>'clicks',
            'unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
        if($imported) $data['_input_origin']='USER_IMPORTED';
        $save=static fn($key)=>Store::save($db,$t,$u,$p,'decline_detection',$data,$key);
        $count=static fn()=>Store::page($db,$t,$u,$p,1,'decline_detection')['total'];
        foreach(['cancel'=>'USER_CANCELLED','stop'=>'USER_STOPPED','timeout'=>'EXECUTION_TIMEOUT'] as $action=>$reason){
            $before=$count();
            $key=bin2hex(random_bytes(16));
            $id=$save($key)['report_id'];
            $source=Store::get($db,$t,$u,$p,$id);
            $job=JobBridge::prepare($db,$t,$u,$p,$id,$data)['job_id'];
            if($action==='cancel'){
                $run=OfflineJobCancellation::cancel($db,$u,$p,$job);
                recoveryCheck($run['job']['status']==='REJECTED','cancel before claim');
                recoveryCheck(OfflineJobCancellation::cancel($db,$u,$p,$job)===$run,'repeat cancellation');
            }else{
                $cmd=OfflineWorkerLimits::command(__FILE__,['--hold',(string)$u,(string)$p,$job,$action]);
                $run=JobSupervisor::runWithTrustedCommand($db,$u,$p,$job,$action==='stop'?6:1,$cmd,true);
                recoveryCheck($run['status']==='FAILED' && $run['stop_confirmed']===true,'child stopped');
                recoveryCheck($run['timed_out']===($action==='timeout'),'stop vs timeout');
            }
            recoveryCheck($run['billing']['decision']==='NO_BILLING_LINK','no billing');
            $record=Repo::read($db,$u,$p,$job);
            recoveryCheck(end($record['events'])['error']===$reason,'terminal reason '.$reason);
            if($action==='stop') recoveryCheck($record['stop_state']==='CONFIRMED','stop confirmed');
            $again=$save($key);
            recoveryCheck($again['replayed'] && $again['report_id']===$id,'lost response');
            recoveryCheck(JobBridge::prepare($db,$t,$u,$p,$id,$data)===$record,'no resurrection');
            try{
                JobSupervisor::run($db,$u,$p,$job,8);
                throw new LogicException('terminal job restarted');
            }catch(DomainException $e){
                recoveryCheck($e->getMessage()==='JOB_NOT_CLAIMABLE','terminal claim refused');
            }
            recoveryCheck(!$db->inTransaction() && Results::read($db,$u,$p,$job)===null,'no partial result');
            recoveryCheck($count()===$before+1,'no duplicate');
            // A deliberate new analysis gets its own key. Do not retry a terminal job in place.
            $newId=$save(bin2hex(random_bytes(16)))['report_id'];
            $next=JobBridge::prepare($db,$t,$u,$p,$newId,$data)['job_id'];
            recoveryCheck($newId!==$id && $next!==$job,'distinct retry');
            $ok=JobSupervisor::run($db,$u,$p,$next,8);
            recoveryCheck($ok['status']==='SUCCEEDED' && $ok['stop_confirmed'] && $ok['billing']['decision']==='NO_BILLING_LINK','real worker');
            recoveryCheck(Results::read($db,$u,$p,$next)['metrics']['alerts']===1,'literal threshold');
            recoveryCheck(Repo::read($db,$u,$p,$job)===$record && Store::get($db,$t,$u,$p,$id)===$source,'immutable prior state');
            recoveryCheck($count()===$before+2,'one deliberate new report');
            $cases[]=compact('daily','imported','action');
        }
    }
    echo json_encode(['status'=>'PASS','checks'=>$n,'cases'=>$cases],JSON_THROW_ON_ERROR).PHP_EOL;
}finally{
    if($db->inTransaction()) $db->rollBack();
    foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)
        $db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);
    $f->cleanup();
}
