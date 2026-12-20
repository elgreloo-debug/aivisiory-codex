<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Executor;

function sameResult(mixed $actual,mixed $expected,string $case):void{
    if($actual!==$expected)throw new RuntimeException($case.' '.json_encode([$actual,$expected]));
}
function rejectInput(callable $attempt):void{
    try{$attempt();}catch(InvalidArgumentException){return;}
    throw new RuntimeException('Expected input rejection');
}
$url='https://example.org/page';
$run=static fn($service,$input)=>array_column(Executor::run($service,$input,7,'en',['url'=>$url])['checks'],null,'code');
$pages=[['url'=>$url,'keywords'=>['base','7','7']]];
foreach(['a','b','c'] as $host)$pages[]=['url'=>"https://$host.example/",'keywords'=>['BASE']];
$period=['start'=>'2026-01-01','end'=>'2026-01-10'];
// Three independent bit sets determine which rivals mention each absent term.
foreach(range(0,511) as $bits){
    $input=$pages;
    $absent=$shared=$every=0;$affected=[];
    foreach(['07','x','y'] as $index=>$term){
        $mask=($bits>>(3*$index))&7;
        $absent+=(int)($mask!==0);
        $shared+=(int)in_array($mask,[3,5,6,7],true);
        $every+=(int)($mask===7);
        for($i=1;$i<=3;$i++)if($mask&(1<<($i-1))){
            $affected[$i]=true;
            array_push($input[$i]['keywords'],$term,strtoupper($term));
        }
    }
    $data=['pages'=>$input]+$period;
    $checks=$run('content_gaps',$data)+$run('competitor_analysis',$data);
    foreach(['B27','J07','J08'] as $id){
        $row=$checks[$id];
        sameResult($row['evidence']['gap_phrases'],$absent,$id);
        sameResult($row['status'],$absent?'NEEDS_REVIEW':'OBSERVED',$id);
        sameResult($row['source'],'USER_IMPORTED_DATA',$id);
        sameResult($row['evidence']['competitor_pages'],3,$id);
        if($id!=='B27')sameResult($row['evidence']['shared_gaps'],$shared,$id);
    }
    sameResult($checks['B27']['evidence']['matched_phrases'],1,'matched');
    sameResult($checks['J07']['evidence']['pages_with_gaps'],count($affected),'coverage');
    sameResult($checks['J08']['evidence']['universal_gaps'],$every,'all');
}
foreach(['content_gaps','competitor_analysis'] as $service){
    foreach([[$pages[0]],array_slice($pages,1),[...$pages,$pages[1]],array_fill(0,26,$pages[0])] as $bad)
        rejectInput(fn()=>$run($service,['pages'=>$bad]+$period));
    $bad=$pages;$bad[1]['keywords']=array_fill(0,501,'x');
    rejectInput(fn()=>$run($service,['pages'=>$bad]+$period));
    rejectInput(fn()=>$run($service,['pages'=>$pages,'end'=>'2025-12-31']+$period));
    foreach([0,1] as $empty){
        $bad=$pages;$bad[$empty]['keywords']=[];
        $rows=$run($service,['pages'=>$bad]+$period);
        foreach($service==='content_gaps'?['B27','J07']:['J08'] as $id)
            sameResult($rows[$id]['status'],'NOT_MEASURED','incomplete '.$id);
    }
    $request=['pages'=>$pages]+$period;
    $key=$service==='content_gaps'?'B27':'J08';
    $digest=fn($input)=>$run($service,$input)[$key]['evidence']['comparison_sha256'];
    sameResult($digest($request)===$digest(['end'=>'2026-01-11']+$request),false,'period');
}
echo "PASS B27 J07 J08 512 masks, provenance, incomplete sets, scope and limits\n";
$timing=fn($series)=>$run('page_seo',['url'=>$url,'html'=>'<html><body>OK</body></html>',
    'page_capture'=>['url'=>$url,'observations'=>$series]])['C22'];
foreach(['lab','field'] as $kind){
    $series=[];
    foreach([3600000,0,0.5,100,200,300,400,500] as $i=>$ms){
        $series[]=['at'=>"2026-01-01T00:00:0{$i}Z",'url'=>$url,'status'=>200,'sample_kind'=>$kind,'response_ms'=>$ms];
        $row=$timing($series);
        sameResult($row['evidence'][$kind.'_p75_ms'],[null,3600000,3600000,100,200,300,400,400][$i],'rank');
        sameResult($row['evidence'][$kind.'_single_ms'],$i===0?3600000:null,'single');
        sameResult($row['evidence'][$kind.'_samples'],$i+1,'count');
    }
    rejectInput(fn()=>$timing([$series[1],$series[0]]));
    rejectInput(fn()=>$timing([$series[1],$series[1]]));
    rejectInput(fn()=>$timing([['at'=>'2026-02-29T00:00:01Z']+$series[0]]));
    rejectInput(fn()=>$timing(array_fill(0,101,$series[0])));
}
echo "PASS C22 lab and field ranks 1..8, limits, calendar and monotonicity\n";
$one=['url'=>$url,'html'=>'<html><body>OK</body></html>','page_capture'=>['url'=>$url],
    'http_evidence'=>['status'=>200,'observed_at'=>'2026-01-01T12:00:00Z','headers'=>[],'response_ms'=>42]];
$http=$run('page_seo',$one)['C22']['evidence'];
sameResult($http['single_response_ms']??null,42,'HTTP duration');
sameResult($http['field_p75_ms'],null,'no invented field percentile');
echo "PASS C22 isolated HTTP duration\n";
