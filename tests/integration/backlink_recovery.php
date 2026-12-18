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
require_once __DIR__.'/../backlink_limits.php';
use AIVisiory\Services\OfflineJobQueue as Queue;
if(($argv[1]??'')==='--parallel'){
    $db=AIVisiory\Infrastructure\Db::connect();
    echo "READY\n";
    flush();
    if(trim((string)fgets(STDIN))!=='start')exit(2);
    echo json_encode(Store::save($db,(int)$argv[2],(int)$argv[3],(int)$argv[4],'backlinks',publicationCases()['press'][0],$argv[5]),JSON_THROW_ON_ERROR);
    exit;
}
function expectDenied(callable $call,string $reason):void{
    try{$call();throw new LogicException("accepted $reason");}
    catch(RuntimeException|DomainException|LengthException $error){
        if($error->getMessage()!==$reason)throw $error;
    }
}
$f=new LargeDatasetFixture();
$db=$f->db;
$p=$f->projects[0];
$u=$f->user;
$t=$f->tenant;
$key=static fn()=>bin2hex(random_bytes(16));
$save=static fn($data,$id)=>Store::save($db,$t,$u,$p,'backlinks',$data,$id);
$count=static fn()=>Store::page($db,$t,$u,$p,1,'backlinks')['total'];
try{
    $shared=$key();
    $children=[];
    for($i=0;$i<4;$i++){
        $proc=proc_open([PHP_BINARY,__FILE__,'--parallel',(string)$t,(string)$u,(string)$p,$shared],
            [['pipe','r'],['pipe','w'],STDERR],$pipes);
        $children[]=[$proc,$pipes];
    }
    foreach($children as [,$pipes])verifyLink(trim((string)fgets($pipes[1]))==='READY','parallel ready');
    foreach($children as [,$pipes]){fwrite($pipes[0],"start\n");fclose($pipes[0]);}
    $outputs=[];
    foreach($children as [$proc,$pipes]){
        $outputs[]=json_decode(stream_get_contents($pipes[1]),true,32,JSON_THROW_ON_ERROR);
        fclose($pipes[1]);
        verifyLink(proc_close($proc)===0,'parallel exit');
    }
    verifyLink(count(array_unique(array_column($outputs,'report_id')))===1&&array_sum(array_column($outputs,'replayed'))===3&&$count()===1,'parallel replay');
    expectDenied(fn()=>$save(publicationCases()['pressFixed'][0],$shared),'IDEMPOTENCY_CONFLICT');
    $id=$outputs[0]['report_id'];
    expectDenied(fn()=>Store::get($db,$t,$f->other,$p,$id),'LOCAL_REPORT_NOT_FOUND');
    expectDenied(fn()=>Store::get($db,$t+1,$u,$p,$id),'FORBIDDEN');
    verifyLink(Store::page($db,$t,$f->other,$p,1,'backlinks')['total']===0,'other member history');
    foreach([[],['rows'=>[]]+qualityCases()['flags'][0]] as $data){
        $report=$save($data,$key())['report_id'];
        $state=$data?'NEEDS_DATA':'NEEDS_CONNECTION';
        verifyLink(Store::get($db,$t,$u,$p,$report)['result']['status']===$state,'empty state');
        verifyLink(Store::page($db,$t,$u,$p,1,'backlinks',$state,'oldest',(string)$report)['total']===1,'empty search');
        expectDenied(fn()=>JobBridge::prepare($db,$t,$u,$p,$report,$data),'REPORT_HAS_NO_ANALYSIS');
    }
    foreach(['project_memberships','tenant_memberships'] as $table){
        $data=publicationCases()['press'][0];
        $id=$save($data,$key())['report_id'];
        $job=JobBridge::prepare($db,$t,$u,$p,$id,$data)['job_id'];
        $claim=Queue::claim($db,$u,$p,$job);
        $result=JobBridge::execute($claim['record'],$claim['input'],$p);
        $complete=fn($value)=>Results::complete($db,$u,$p,$job,$claim['record']['revision'],$value);
        expectDenied(fn()=>$complete($result+['overflow'=>str_repeat('x',4194304)]),'JOB_RESULT_TOO_LARGE');
        $where=' WHERE tenant_id=? AND user_id=?'.($table==='project_memberships'?' AND project_id=?':'');
        $args=$table==='project_memberships'?[$t,$u,$p]:[$t,$u];
        $db->prepare("UPDATE $table SET revoked_at=UTC_TIMESTAMP()".$where)->execute($args);
        expectDenied(fn()=>$complete($result),'FORBIDDEN');
        expectDenied(fn()=>Store::get($db,$t,$u,$p,$id),'FORBIDDEN');
        expectDenied($count,'FORBIDDEN');
        expectDenied(fn()=>$save($data,$key()),'FORBIDDEN');
        verifyLink(!$db->inTransaction()&&Results::read($db,$u,$p,$job)===null,'atomic refusal');
        $db->prepare("UPDATE $table SET revoked_at=NULL".$where)->execute($args);
        verifyLink($complete($result)['status']==='SUCCEEDED','restored commit');
        expectDenied(fn()=>$complete($result),'JOB_NOT_RUNNING');
    }
    echo "PASS Backlinks 4 concurrent saves, conflicting key, user and tenant isolation, empty history, two revocations after claim and restored commit\n";
    $start=hrtime(true);
    $before=$count();
    foreach([fullLinkInput(1048577),['rows'=>array_fill(0,1001,qualityCases()['flags'][0]['rows'][0])]+qualityCases()['flags'][0]] as $bad){
        try{$save($bad,$key());throw new LogicException('overflow accepted');}catch(InvalidArgumentException $expected){}
        verifyLink(!$db->inTransaction()&&$count()===$before,'overflow leaked');
    }
    foreach([largeBacklinks(),fullLinkInput(1048576)] as $data){
        $id=$save($data,$key())['report_id'];
        $job=JobBridge::prepare($db,$t,$u,$p,$id,$data)['job_id'];
        $run=JobSupervisor::run($db,$u,$p,$job,30);
        verifyLink($run['status']==='SUCCEEDED'&&$run['billing']['decision']==='NO_BILLING_LINK','large worker');
        $result=Results::read($db,$u,$p,$job);
        $source=Store::get($db,$t,$u,$p,$id)['result'];
        // MySQL JSON normalizes object keys, the worker LONGTEXT retains insertion order.
        verifyLink($result["metrics"]["backlinks"]===1000&&count($result["detail"]["links"])===1000&&count($source["detail"]["links"])===1000,"row count");
        foreach($result["detail"]["links"] as $i=>$row){
            $stored=$source["detail"]["links"][$i];
            ksort($row);ksort($stored);
            verifyLink($row===$stored,"stored link mismatch ".$i);
            foreach(["anchor","source_url","target_url"] as $field)verifyLink($row[$field]===$data["rows"][$i][$field],"input mismatch ".$field." ".$i);
        }
        $seconds=(hrtime(true)-$start)/1e9;
        verifyLink($seconds<60&&memory_get_peak_usage(true)<=134217728,'resource budget');
        printf("PASS Backlinks %s input=%d result=%d elapsed cumulative=%.3fs parent peak=%d\n",$result['source'],strlen(json_encode($data)),strlen(json_encode($result,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),$seconds,memory_get_peak_usage(true));
    }
    foreach([qualityCases()['flags'][0],historyCases()['changed'][0],publicationCases()['press'][0]] as $data){
        foreach([false,true] as $imported){
            if($imported)$data['_input_origin']='USER_IMPORTED';
            $expected=count($data['rows']);
            $nextKey=static fn($token)=>$save($data,$token);
            foreach(['cancel'=>'USER_CANCELLED','stop'=>'USER_STOPPED','timeout'=>'EXECUTION_TIMEOUT'] as $action=>$reason){
                $before=$count();
                $token=bin2hex(random_bytes(16));
                $id=$nextKey($token)['report_id'];
                $source=Store::get($db,$t,$u,$p,$id);
                $job=JobBridge::prepare($db,$t,$u,$p,$id,$data)['job_id'];
                if($action==='cancel'){
                    $run=OfflineJobCancellation::cancel($db,$u,$p,$job);
                    verifyLink($run['job']['status']==='REJECTED','cancel before claim');
                    verifyLink(OfflineJobCancellation::cancel($db,$u,$p,$job)===$run,'repeat cancellation');
                }else{
                    $cmd=OfflineWorkerLimits::command(__FILE__,['--hold',(string)$u,(string)$p,$job,$action]);
                    $run=JobSupervisor::runWithTrustedCommand($db,$u,$p,$job,$action==='stop'?6:1,$cmd,true);
                    verifyLink($run['status']==='FAILED' && $run['stop_confirmed']===true,'child stopped');
                    verifyLink($run['timed_out']===($action==='timeout'),'stop vs timeout');
                }
                verifyLink($run['billing']['decision']==='NO_BILLING_LINK','no billing');
                $record=Repo::read($db,$u,$p,$job);
                verifyLink(end($record['events'])['error']===$reason,'terminal reason '.$reason);
                if($action==='stop') verifyLink($record['stop_state']==='CONFIRMED','stop confirmed');
                $again=$nextKey($token);
                verifyLink($again['replayed'] && $again['report_id']===$id,'lost response');
                verifyLink(JobBridge::prepare($db,$t,$u,$p,$id,$data)===$record,'no resurrection');
                try{
                    JobSupervisor::run($db,$u,$p,$job,8);
                    throw new LogicException('terminal job restarted');
                }catch(DomainException $e){
                    verifyLink($e->getMessage()==='JOB_NOT_CLAIMABLE','terminal claim refused');
                }
                verifyLink(!$db->inTransaction() && Results::read($db,$u,$p,$job)===null,'no partial result');
                verifyLink($count()===$before+1,'no duplicate');
                // A deliberate new analysis gets its own key. Do not retry a terminal job in place.
                $newId=$nextKey(bin2hex(random_bytes(16)))['report_id'];
                $next=JobBridge::prepare($db,$t,$u,$p,$newId,$data)['job_id'];
                verifyLink($newId!==$id && $next!==$job,'distinct retry');
                $ok=JobSupervisor::run($db,$u,$p,$next,8);
                verifyLink($ok['status']==='SUCCEEDED' && $ok['stop_confirmed'] && $ok['billing']['decision']==='NO_BILLING_LINK','real worker');
                verifyLink(Results::read($db,$u,$p,$next)['metrics']['backlinks']===$expected,'backlink count');
                verifyLink(Repo::read($db,$u,$p,$job)===$record && Store::get($db,$t,$u,$p,$id)===$source,'immutable prior state');
                verifyLink($count()===$before+2,'one deliberate new report');
            }
        }
    }
    $history=Store::page($db,$t,$u,$p,2,'backlinks');
    verifyLink($history['total']===43&&count($history['items'])===20,'second page');
    verifyLink(Store::page($db,$t,$u,$p,3,'backlinks')['items'][2]['id']==$outputs[0]['report_id'],'oldest preserved');
    echo "PASS Backlinks 18 cancellation, stop and timeout cases with terminal retry, real recovery, immutable history and no billing\n";
}finally{
    if($db->inTransaction()) $db->rollBack();
    foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','service_runs'] as $table)
        $db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);
    $f->cleanup();
}
