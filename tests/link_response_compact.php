<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{CompactServiceResponse as Compact,Executor,ReportBudget as Budget,ReportDetailGrid as Grid};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
function responseCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
function responseReport(array $data):array {
    global $fixture;
    $report=Executor::run('broken_links',$data,7,'ru',['url'=>$fixture['url']]);
    return ['id'=>1,'service_id'=>'broken_links','source'=>$report['source'],'state'=>$report['status'],'result'=>$report];
}
$sample=$fixture['inputs']['broken_links'];
$bytes=static fn($r)=>strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
foreach([0,1,20,21,200] as $count){
    $tags='';$http=[];
    for($i=0;$i<$count;$i++){
        $path='/catalog/item-'.sprintf('%03d',$i);
        $tags.='<a href="'.$path.'">Item '.$i.'</a>';
        $http[]=['url'=>'https://example.org'.$path,'status'=>404,'observed_at'=>'2026-10-26T10:00:00Z'];
    }
    $data=['html'=>str_replace('<a href="/missing">Details</a>',$tags,$sample['html'])];
    if($http)$data['link_responses']=$http;
    $saved=responseReport($data);
    $short=Compact::prepare($saved,'compact');
    responseCheck(Compact::prepare($saved,null)===$saved&&Grid::eligible($saved)===($count>0),'Eligibility');
    if(!$count){
        responseCheck($short===$saved,'No responses must not create observations');
        continue;
    }
    responseCheck($short['detail_grid']['count']===$count&&$short['detail_grid']['recommendations_count']===$count
        &&$short['result']['recommendations']===[]&&$bytes($short)<28000,'Bounded compact reply');
}
$r=$saved['result'];
$cap=Budget::limit('broken_links',$r);
responseCheck($bytes($r)>Budget::DEFAULT_BYTES&&$bytes($r)<$cap&&$cap<=6291456,'Bounded storage allowance');
responseCheck(Budget::limit('broken_links',$r,true)===Budget::DEFAULT_BYTES,'Provider limit');
foreach(['service','scope','billing_status','source','version','status'] as $key){
    $bad=$r;
    $bad[$key]='OTHER';
    responseCheck(Budget::limit('broken_links',$bad)===Budget::DEFAULT_BYTES,'Unrecognized '.$key);
}
$bad=$saved;
$bad['result']['detail']['provider_execution']=['id'=>1];
responseCheck(!Grid::eligible($bad)&&Compact::prepare($bad,'compact')===$bad
    &&Budget::limit('broken_links',$bad['result'])===Budget::DEFAULT_BYTES,'Provider guard');
$bad=$saved;
$bad['result']['detail']['link_response_analysis']['observations'][0]['status']=200;
responseCheck(Compact::prepare($bad,'compact')===$bad
    &&Budget::limit('broken_links',$bad['result'])===Budget::DEFAULT_BYTES,'Conflicting captures');
$bad=$saved;
$bad['result']['checks']=array_slice($r['checks'],0,-1);
responseCheck(Compact::prepare($bad,'compact')===$bad,'Unpaired check');
$bad=$saved;
$bad['result']['recommendations'][]=$r['recommendations'][0];
responseCheck(Compact::prepare($bad,'compact')===$bad,'Duplicate recommendation');
$sample['link_responses'][0]['status']=200;
$clean=Compact::prepare(responseReport($sample),'compact');
responseCheck(($clean['detail_grid']['count']??0)===1&&!isset($clean['detail_grid']['recommendations_count']),'No false issue');
echo 'PASS compact HTTP response data 0/1/20/21/200, unchanged full report, provider and shape guards, bytes ',$bytes($saved),' to ',$bytes($short),PHP_EOL;
