<?php
declare(strict_types=1);

use AIVisiory\ServiceWorkbench\{Csv,Executor,Pdf,PdfBudget,ReportBudget,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';

$verify=static function(bool $pass,string $why):void{
    if(!$pass)throw new RuntimeException($why);
};
$reject=static function(callable $fn,string $reason)use($verify):void{
    try{$fn();}catch(InvalidArgumentException $e){
        $verify($e->getMessage()===$reason,$e->getMessage().' instead of '.$reason);
        return;
    }
    throw new RuntimeException('Expected '.$reason);
};
$service='cannibalization';
$rows=[];
$longKey='=test'.str_repeat('z',260);
for($i=0;$i<1000;$i++){
    $rows[]=['query'=>$i<2?$longKey:'coffee beans '.intdiv($i,2),'device'=>'mobile','country'=>'ua',
        'date'=>'2026-01-01','url'=>'https://large.example/landing/'.$i.($i===999?str_repeat('x',270):''),
        'position'=>1+($i%17)/4,'clicks'=>2,'impressions'=>80];
}
$data=['start'=>'2026-01-01','end'=>'2026-01-02','rows'=>$rows];
foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $source){
    if($source==='USER_IMPORTED')$data['_input_origin']=$source;
    $verify(strlen(json_encode($data,JSON_THROW_ON_ERROR))<1048576,'unexpected input size');
    $r=Executor::run($service,$data,7,'ru',['url'=>'https://large.example/']);
    $json=json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $verify($r['source']===$source&&count($r['detail']['overlaps'])===500&&
        count($r['detail']['query_page_summaries'])===500&&count($r['recommendations'])===500,'missing rows or tasks');
    $verify(strlen($json)>ReportBudget::DEFAULT_BYTES&&ReportBudget::limit($service,$r)===6291456,'unexpected native limit');
    ReportBudget::assertFits($service,$r,$json);
    unset($r);
}
// Exports operate on the decoded report, including whole-valued positions.
$r=json_decode($json,true,64,JSON_THROW_ON_ERROR);
$record=['result'=>$r,'id'=>1,'service_id'=>$service,'page_url'=>'https://large.example/',
    'created_at'=>'2026-05-01 12:00:00','source'=>$source,'state'=>'PARTIAL'];
$csv=Csv::render($record);
$verify(str_contains($csv,".query,'".$longKey)&&str_contains($csv,'.evidence.groups.'.$longKey.'.impressions')&&
    str_contains($csv,'result.detail.overlaps.499.pages.1.url,'.$rows[999]['url'])&&
    str_contains($csv,'result.detail.query_page_summaries.499.pages.1.url,')&&
    str_contains($csv,'result.recommendations.499.recommendation_id,'),'lost data or unsafe spreadsheet value');
unset($csv);
$pdf=Pdf::render($record,'ru');
$verify(str_starts_with($pdf,'%PDF-')&&str_ends_with(trim($pdf),'%%EOF'),'incomplete PDF');
unset($pdf);

$reject(fn()=>ReportBudget::assertFits($service,$r,str_repeat('x',6291457)),'REPORT_TOO_LARGE');
$reject(fn()=>ReportBudget::assertFits($service,$r,$json,true),'REPORT_TOO_LARGE');
$reject(fn()=>ReportBudget::assertFits('gsc',$r,$json),'REPORT_TOO_LARGE');
$reject(fn()=>PdfBudget::assertFits($r,50001),'PDF_TOO_LARGE');
$reject(fn()=>ServiceInputProtocol::normalize($service,['padding'=>str_repeat('x',1048576)]+$data),'INPUT_TOO_LARGE');
$reject(fn()=>Executor::run($service,['rows'=>[...$rows,$rows[0]]]+$data,7,'en'),'INVALID_ROWS');
foreach(['source'=>'MOCK_FIXTURE','state'=>'COMPLETE','service_id'=>'gsc'] as $key=>$value)
    $reject(fn()=>Csv::render([$key=>$value]+$record),'REPORT_TOO_LARGE');
$reject(fn()=>Csv::render(['result'=>['items'=>range(1,10500)]]),'REPORT_TOO_COMPLEX');
$reject(fn()=>Csv::render(['result'=>[str_repeat('x',257)=>1]]),'INVALID_REPORT_FIELD');

$ordinary=static function(array $bad,string $label)use($service,$verify):void{
    $verify(ReportBudget::limit($service,$bad)===ReportBudget::DEFAULT_BYTES&&
        PdfBudget::limit($bad)===PdfBudget::DEFAULT_LINES,'widened scope for '.$label);
};
foreach(['source'=>'USER_SUPPLIED_DATA','service'=>'gsc','parent_service'=>'gsc','version'=>'legacy',
    'billing_status'=>'CHARGED','scope'=>'SELECTED_SUPPLIED_PAGE','status'=>'COMPLETE','url'=>'https://large.example/'] as $k=>$v)
    $ordinary([$k=>$v]+$r,$k);
foreach(['provider_execution','groq_import_receipt','method','foreign'] as $key){
    $bad=$r;
    $bad['detail'][$key]=[];
    $ordinary($bad,$key);
}
foreach(['fixture','charge','page','scope','days','metrics','provenance','summary','signal','duplicate','evidence',
    'task','project','id','dimension'] as $case){
    $bad=$r;
    switch($case){
        case 'fixture':$bad['input_provenance']['fixture_is_demo']=true;break;
        case 'charge':$bad['billing']['charged_cents']=1;break;
        case 'page':$bad['detail']['overlaps'][0]['pages'][1]['url']='https://foreign.example/';break;
        case 'scope':$bad['detail']['overlaps'][0]['pages'][1]['date']='2026-01-02';break;
        case 'days':$bad['detail']['query_page_summaries'][0]['pages'][0]['observed_days']=2;break;
        case 'metrics':$bad['metrics']['queries_with_multiple_pages']--;break;
        case 'provenance':$bad['metric_provenance']['overlap_contexts']['source']='MOCK_FIXTURE';break;
        case 'summary':$bad['detail']['query_page_summaries'][]=$r['detail']['query_page_summaries'][0];break;
        case 'signal':$bad['checks'][0]['source']='MOCK_FIXTURE';break;
        case 'duplicate':$bad['checks'][0]=$bad['checks'][1];break;
        case 'evidence':$bad['detail']['dataset_factor_observations']['E12']['evidence']['same_context_overlaps']=[];break;
        case 'task':$bad['recommendations'][0]=$bad['recommendations'][1];break;
        case 'project':$bad['recommendations'][0]['project_id']++;break;
        case 'id':$bad['recommendations'][0]['recommendation_id']=$bad['recommendations'][1]['recommendation_id'];break;
        case 'dimension':
            $bad['detail']['dataset_factor_observations']['K05']['evidence']['groups'][$longKey]['impressions']++;
            foreach($bad['checks'] as $i=>$check)if($check['code']==='K05')
                $bad['checks'][$i]['evidence']=$bad['detail']['dataset_factor_observations']['K05']['evidence'];
            break;
    }
    $ordinary($bad,$case);
}
// A query seen on different days does not necessarily have a dated overlap.
// Missing dimensions, zero-impression rows and normalized root URLs are valid.
$mixed=array_slice($rows,0,5);
$mixed[0]['url']='https://large.example?'.str_repeat('x',2048-strlen('https://large.example?'));
$mixed[1]['date']='2026-01-02';
$mixed[4]['clicks']=$mixed[4]['impressions']=0;
$mixed[4]['position']=null;
foreach($mixed as &$row)unset($row['device'],$row['country']);
unset($row);
$small=Executor::run($service,['rows'=>$mixed]+$data,7,'uk');
$verify(count($small['detail']['query_page_summaries'])===2&&count($small['detail']['overlaps'])===1&&
    ReportBudget::isLocalSearch($service,$small),'mixed cross-date and same-day rows');
echo "PASS overlap budget, 1000 rows, 500 contexts, complete CSV and PDF, storage and scope guards\n";
