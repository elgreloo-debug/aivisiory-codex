<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||getenv('DASHBOARD_ADDRESS')!=='127.0.0.1:18235')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;

$f=new LargeDatasetFixture();
$db=$f->db;
try{
    require_once __DIR__.'/../support/ObservationCases.php';
    require_once __DIR__.'/../support/SourceFactorCases.php';
    require_once __DIR__.'/../support/ContentReviewCases.php';
    $url='https://example.org/page';
    $cases=[];
    $answersOnly=($argv[1]??null)==='--answers-only';
    if($answersOnly)putenv('AIVISIORY_FACTOR_SUITE=answers');
    foreach(['en','ru','ua'] as $lang){
        foreach([false,true] as $after){
            if($answersOnly){
                $data=observedCase($after);
                $first=['id'=>'a','date'=>'2026-02-02','question'=>'Which brands?', 'state'=>'completed',
                    'answer'=>$after?'Acme':'AcmePlus','links'=>$after?[]:['https://other.example/']];
                $second=['id'=>'b','question'=>'Which shops?','state'=>$after?'completed':'timeout',
                    'answer'=>'','links'=>[]]+$first;
                $data['page_capture']['content_review']['observed']['records']=['answer_sample'=>[
                    'engine'=>'groq','model'=>'test','language'=>'en','start'=>'2026-02-01','end'=>'2026-02-03',
                    'plan'=>['Which brands?','Which shops?'],'results'=>[$first,$second],
                    'brand'=>'Acme','competitor'=>'https://other.example/']];
                $cases[]=compact('lang','after','data')+['service'=>'page_seo','observed'=>[
                    'G22'=>$after?100:50,'G23'=>$after?0:100,'G24'=>$after,'G28'=>$after?50:100]];
                continue;
            }
            $cases[]=compact('lang','after')+['service'=>'page_seo','data'=>contentReviewCase($after)];
            $cases[]=compact('lang','after')+['service'=>'page_seo','data'=>observedCase($after),'observed'=>observedExpected($after)];
            foreach(pageFactorCases($after) as $service=>$data){
                $cases[]=compact('lang','after','service','data');
            }
            foreach(sourceFactorCases($after) as $service=>$data){
                $cases[]=compact('lang','after','service','data')+['source'=>true];
            }
        }
    }
    $db->prepare("UPDATE projects SET hostname=? WHERE id=? AND tenant_id=?")->execute(["example.org",$f->projects[0],$f->tenant]);
    $db->prepare("INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)")->execute([$f->tenant,$f->projects[0],$url,hash("sha256",$url,true)]);
    ob_start();
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    putenv('SID='.session_id());
    session_write_close();
    putenv('PROJECT='.$f->projects[0]);
    $proc=proc_open(['node','tests/integration/page_factors.cjs'],[['pipe','r'],STDOUT,STDERR],$pipes);
    fwrite($pipes[0],json_encode($cases,JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $exit=proc_close($proc);
    if($exit!==0)throw new RuntimeException('browser checks');
}finally{
    if(session_id()!==''){session_start(Security::sessionOptions(false));$_SESSION=[];session_destroy();}
    $db->prepare("DELETE FROM service_runs WHERE tenant_id=?")->execute([$f->tenant]);
    $db->prepare("DELETE FROM project_urls WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
