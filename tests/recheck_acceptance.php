<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/../scripts/AcceptanceBatch.php';

function expectBatch(bool $ok,string $case):void {
    if (!$ok) throw new RuntimeException("Failed: $case");
}
function rejectBatch(callable $f,string $message):void {
    try { $f(); } catch (RuntimeException $e) {
        expectBatch(str_contains($e->getMessage(),$message),$e->getMessage());
        return;
    }
    throw new RuntimeException("Accepted invalid case: $message");
}
function gitBatch(string ...$args):string {
    return trim(AcceptanceBatch::command(['git',...$args]));
}
function commitBatch():void {
    gitBatch('add','.');
    gitBatch('-c','user.name=Test','-c','user.email=test@example.invalid','-c','commit.gpgsign=false','commit','-qm','fixture');
}
function checkIndexBatch(bool $expected):void {
    $p=proc_open([PHP_BINARY,'scripts/check_staged_acceptance.php'],[['file','/dev/null','r'],['pipe','w'],['redirect',1]],$pipes);
    $out=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    expectBatch((proc_close($p)===0)===$expected,"index $out");
}
$dir=sys_get_temp_dir().'/acceptance-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) exit(1);
foreach (['GIT_DIR','GIT_WORK_TREE','GIT_INDEX_FILE','GIT_COMMON_DIR','GIT_OBJECT_DIRECTORY','GIT_ALTERNATE_OBJECT_DIRECTORIES'] as $var) putenv($var);
try {
    chdir($dir);
    gitBatch('init','-q');
    mkdir('scripts');
    copy(__DIR__.'/../scripts/check_staged_acceptance.php','scripts/check_staged_acceptance.php');
    copy(__DIR__.'/../scripts/AcceptanceRegression.php','scripts/AcceptanceRegression.php');
    mkdir('.github/workflows',0700,true);
    $workflow='.github/workflows/test.yml';
    file_put_contents($workflow,'fixture');
    $root='verification/full-acceptance/factor/';
    mkdir($root,0700,true);
    $prior='verification/prior.txt';
    file_put_contents($prior,'original');
    foreach (['shared','other','added'] as $source) file_put_contents($source,'v1');
    foreach (['A01','A02','A03'] as $key) {
        $row=['object'=>"factor/$key",'sha'=>str_repeat('a',40),'reviewer'=>'fixture',
          'ci'=>['status'=>'PASS','sha'=>str_repeat('a',40),'evidence'=>$prior],
          'sources'=>[($key==='A03'?'other':'shared')=>hash('sha256','v1')],
          'evidence'=>[$prior=>hash_file('sha256',$prior)],
          'gates'=>['specification'=>['status'=>'PASS','evidence'=>$prior]]];
        file_put_contents("$root$key.json",json_encode($row).($key==='A01'?'':"\n"));
    }
    commitBatch();
    expectBatch(!(new AcceptanceBatch('HEAD'))->plan()['jobs'],'clean');
    file_put_contents('shared','v2');
    gitBatch('add','shared');
    file_put_contents('shared','v1');
    checkIndexBatch(false);
    file_put_contents('shared','v2');
    commitBatch();
    $b=new AcceptanceBatch('HEAD');
    $plan=$b->plan();
    expectBatch(count($plan['jobs'])===1 && $plan['affected']===['factor'=>2,'service'=>0,'gates'=>2],'grouping');
    expectBatch(count($b->workflowPlan()['unmapped'])===2,'no CI inferred from an unstructured receipt');
    $run=['id'=>9,'path'=>$workflow,'head_sha'=>$b->sha,'status'=>'completed','conclusion'=>'success',
          'repository'=>['full_name'=>'elgreloo-debug/aivisiory-codex']];
    $mock=fn($id)=>$run;
    $plan['reviewer']='fixture';
    rejectBatch(fn()=>$b->patch($plan,$mock),'Unverified job');
    $plan['jobs'][$prior]=array_replace($plan['jobs'][$prior],['status'=>'PASS','runs'=>[$workflow=>9],
       'results'=>['positive'=>'synthetic','negative'=>'synthetic','integration'=>'synthetic'],'sources'=>['factor/A01'=>['added']]]);
    $bad=$plan;
    unset($bad['jobs'][$prior]['coverage']['factor/A01']);
    rejectBatch(fn()=>$b->patch($bad,$mock),'Unverified job');
    rejectBatch(fn()=>$b->patch(['target'=>'other']+$plan,$mock),'stale');
    foreach (['head_sha'=>'wrong','status'=>'queued','conclusion'=>'failure','path'=>'other','repository'=>[]] as $k=>$v)
        rejectBatch(fn()=>$b->patch($plan,fn()=>[$k=>$v]+$run),'Unconfirmed GitHub');
    $patch=$b->patch($plan,$mock);
    $file=$root.'A01.json';
    $saved=file_get_contents($file);
    file_put_contents($file,str_replace(hash('sha256','v1'),hash('sha256','v2'),$saved));
    gitBatch('add',$file);
    checkIndexBatch(false);
    file_put_contents($file,$saved);
    gitBatch('add',$file);
    file_put_contents('.git/fixture.patch',$patch);
    gitBatch('apply','--index','.git/fixture.patch');
    checkIndexBatch(true);
    expectBatch(!str_contains(gitBatch('diff','--cached','--name-only'),'A03'),'untouched record');
    commitBatch();
    $clean=new AcceptanceBatch('HEAD');
    expectBatch(!$clean->plan()['jobs'],'valid receipt');
    $noLookup=fn()=>throw new RuntimeException('Unexpected lookup');
    expectBatch(!$clean->workflowPlan($noLookup)['workflows'],'unchanged dependencies require no runs');
    file_put_contents('added','v3');
    commitBatch();
    $changed=new AcceptanceBatch('HEAD');
    expectBatch($changed->plan()['affected']['factor']===1,'new dependency');
    $current=['head_sha'=>$changed->sha,'id'=>10]+$run;
    $snapshot=static fn(array $runs)=>['total_count'=>count($runs),'workflow_runs'=>$runs];
    $state=static fn(array $runs)=>$changed->workflowPlan(fn()=>$snapshot($runs))['workflows'][$workflow]['status'];
    expectBatch($changed->workflowPlan()['workflows'][$workflow]['status']==='NOT_CHECKED','offline status');
    expectBatch($state([])==='NO_RUN','no prior run');
    expectBatch($state([$current])==='REVIEW_RESULT','result requires review');
    expectBatch($state([['status'=>'queued']+$current])==='WAIT','already queued');
    expectBatch($state([['conclusion'=>'failure']+$current])==='INVESTIGATE','failed run');
    expectBatch($state([$current,['id'=>11]+$current])==='REVIEW_MULTIPLE','duplicate executions');
    rejectBatch(fn()=>$state([$run]),'Unrelated run');
    rejectBatch(fn()=>$state([['repository'=>[]]+$current]),'Unrelated run');
    rejectBatch(fn()=>$changed->workflowPlan(fn()=>['total_count'=>1]+$snapshot([])),'Incomplete run');
    file_put_contents($prior,'altered');
    commitBatch();
    $tampered=new AcceptanceBatch('HEAD');
    expectBatch(count($tampered->plan()['blocked'][$prior])===3,'prior proof retained');
    expectBatch(!$tampered->workflowPlan($noLookup)['inventory_checked'],'blocked plan stays offline');
    rejectBatch(fn()=>$tampered->patch($tampered->plan(),$mock),'stale');
    echo "PASS isolated recheck, staged index, CI rejection, patch, scope, provenance and tamper detection\n";
} finally {
    chdir(__DIR__);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        if ($f->isDir()&&!$f->isLink()) rmdir($f->getPathname()); else unlink($f->getPathname());
    }
    rmdir($dir);
}
