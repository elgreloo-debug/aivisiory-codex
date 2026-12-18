<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_integrity.php';
require_once __DIR__.'/backlink_publications.php';
require_once __DIR__.'/../src/Services/OfflineJobResultStore.php';
use AIVisiory\ServiceWorkbench\Executor;
use AIVisiory\Services\OfflineJobResultStore as Results;

function fullLinkInput(int $bytes):array{
    $d=largeBacklinks()+['_input_origin'=>'USER_IMPORTED'];
    $left=$bytes-strlen(json_encode($d,JSON_THROW_ON_ERROR));
    foreach($d['rows'] as &$row){
        if($left<=0)break;
        $n=min(490,$left);
        $row['source_url'].=str_repeat('x',$n);
        $left-=$n;
    }
    verifyLink(strlen(json_encode($d,JSON_THROW_ON_ERROR))===$bytes,'exact input boundary');
    return $d;
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
$run=static fn(array $d)=>Executor::run('backlinks',$d,1);
$limit=new ReflectionMethod(Results::class,'resultLimit');
foreach(['USER_IMPORTED','USER_SUPPLIED_DATA'] as $origin){
    $data=largeBacklinks();
    if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;
    $report=$run($data);
    $bytes=strlen(json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    verifyLink($report['source']===$origin&&$bytes>1048576&&$limit->invoke(null,'report-1','backlinks',$report)===4194304,'large report result budget');
    foreach([['task','backlinks',[]],['report-1','ga4',[]],['report-1','backlinks',['version'=>'old']],
        ['report-1','backlinks',['detail'=>['provider_execution'=>[]]]],['report-1','backlinks',['source'=>'EXTERNAL']]] as [$job,$id,$patch])
        verifyLink($limit->invoke(null,$job,$id,$patch+$report)===1048576,'unrelated budget changed');
}
$full=$run(fullLinkInput(1048576));
verifyLink($full['metrics']['backlinks']===1000,'maximum input');
verifyLink($run([])['status']==='NEEDS_CONNECTION','absent data');
$input=publicationCases()['press'][0];
unset($input['publications']);
verifyLink($run(['rows'=>[]]+$input)['status']==='NEEDS_DATA','empty snapshot');
foreach(['rows','target_url','observed_at'] as $field){
    $bad=$input;
    unset($bad[$field]);
    try{$run($bad);throw new LogicException("missing $field");}catch(InvalidArgumentException $ok){}
}
foreach([fullLinkInput(1048577),['observed_at'=>'2026-02-30T12:00:00Z']+$input,
    ['rows'=>[['anchor'=>str_repeat('x',501)]+$input['rows'][0]]]+$input,
    ['rows'=>[['source_url'=>'ftp://example.org']+$input['rows'][0]]]+$input,
    ['publications'=>['brand'=>'A','pages'=>[]]]+$input] as $bad){
    try{$run($bad);throw new LogicException('bad snapshot accepted');}catch(InvalidArgumentException $ok){}
}
echo "PASS Backlinks input 1048576 and +1, missing/invalid/empty, two origins and scoped worker caps\n";
