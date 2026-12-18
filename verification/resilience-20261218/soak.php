<?php
declare(strict_types=1);
// One local process. Each pass performs fresh computations, no remote calls.
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol,ReportBudget};
require_once 'src/ServiceWorkbench/Store.php';
require_once 'tests/support/ServiceCases32.php';
if(PHP_SAPI!=='cli'||ini_get('memory_limit')!=='128M')exit(77);
$cases=cases32();
$context=['url'=>'https://example.org/page','records'=>[]];
$context['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,'en',$context)];
$start=hrtime(true);$cycles=0;$max=0;$samples=[];$reference=[];
do{
    $lang=['en','ru','ua'][$cycles%3];
    foreach($cases as $name=>$data){
        $id=explode('/',$name)[0];
        $tick=hrtime(true);
        $r=Executor::run($id,ServiceInputProtocol::normalize($id,$data),7,$lang,$context);
        $json=json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        ReportBudget::assertFits($id,$r,$json);
        $metrics=hash('sha256',serialize($r['metrics']));
        $reference[$lang][$name]??=$metrics;
        if($r['status']!=='PARTIAL'||$r['service']!==$id||$reference[$lang][$name]!==$metrics)
            throw new RuntimeException("Unexpected result $lang $name");
        $max=max($max,hrtime(true)-$tick);
    }
    $cycles++;
    $elapsed=(hrtime(true)-$start)/1e9;
    if($elapsed>=count($samples)*30)$samples[]=memory_get_usage(true);
    usleep(50000);
}while($elapsed<300);
$peak=memory_get_peak_usage(true);
if($cycles<30||$peak>128*1048576||$max>60e9||end($samples)-$samples[1]>8*1048576)
    throw new RuntimeException('Profile exceeded');
echo json_encode(['seconds'=>$elapsed,'cycles'=>$cycles,'cases'=>count($cases),'executions'=>count($cases)*$cycles,
    'peak_bytes'=>$peak,'samples_bytes'=>$samples,'slowest_seconds'=>$max/1e9],JSON_PRETTY_PRINT)."\n";
