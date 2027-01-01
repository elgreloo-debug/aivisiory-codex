<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Csv,Executor,ReportBudget,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';

$verify=static function(bool $pass,string $why):void{
    if(!$pass)throw new RuntimeException($why);
};
$reject=static function(callable $fn,string $reason)use($verify):void{
    try{$fn();}catch(InvalidArgumentException $e){
        $verify($e->getMessage()===$reason,$e->getMessage());
        return;
    }
    throw new RuntimeException('Expected '.$reason);
};
$sample=static function(int $length):array{
    $responses=[];
    for($i=0;$i<100;$i++){
        $citations=[];
        for($j=0;$j<50;$j++){
            $citations[]="https://d$j.example".($j===0?'':"/item-$i-".str_repeat('x',$length));
        }
        $responses[]=['provider'=>'=example','model'=>'fixture','observed_at'=>'2025-02-01T00:00:00Z',
            'prompt'=>"Question $i",'answer'=>'A private answer about Brand','citations'=>$citations];
    }
    return ['entity'=>'Brand','responses'=>$responses];
};
$service='ai_mentions';
foreach([0,175] as $padding){
    $data=$sample($padding);
    if($padding)$data['_input_origin']='USER_IMPORTED';
    $r=Executor::run($service,$data,1,'uk');
    $json=json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $verify(strlen(json_encode($data,JSON_THROW_ON_ERROR))<=1048576,'ordinary input exceeded');
    $verify($padding?strlen($json)>1048576:strlen($json)<ReportBudget::DEFAULT_BYTES,'test range');
    ReportBudget::assertFits($service,$r,$json);
    $record=['id'=>2,'service_id'=>$service,'source'=>$r['source'],'result'=>$r];
    $csv=Csv::render($record);
    $verify(substr_count($csv,'.citations.')===5000&&substr_count($csv,'.citation_hosts.')===5000,'lost citations');
    $verify(str_contains($csv,".99.citations.49,https://d49.example/item-99-")&&
        str_contains($csv,".99.citation_hosts.49,d49.example")&&str_contains($csv,".provider,'=example")&&
        !str_contains($csv,'private answer')&&!str_contains($csv,'Question 99'),'unescaped or private data');
    if(!$padding){
        $mixed=$r;
        $mixed['detail']['groq_import_receipt']=[];
        $reject(fn()=>Csv::render(['result'=>$mixed]),'REPORT_TOO_COMPLEX');
        $reject(fn()=>Csv::render(['service_id'=>'rank_tracking','result'=>$r]),'REPORT_TOO_COMPLEX');
    }
}
$max=ReportBudget::limit($service,$r);
$verify($max>1048576&&$max<3*1048576,'unexpected native budget');
$reject(fn()=>ReportBudget::assertFits($service,$r,str_repeat('x',$max+1)),'REPORT_TOO_LARGE');
$reject(fn()=>ReportBudget::assertFits($service,$r,$json,true),'REPORT_TOO_LARGE');
$reject(fn()=>ReportBudget::assertFits('gsc',$r,$json),'REPORT_TOO_LARGE');
$reject(fn()=>ServiceInputProtocol::normalize($service,$sample(230)),'INPUT_TOO_LARGE');
$ordinary=static function(array $bad)use($service,$verify,$reject):void{
    $verify(ReportBudget::limit($service,$bad)===ReportBudget::DEFAULT_BYTES,'scope widened');
    $reject(fn()=>Csv::render(['result'=>$bad]),'REPORT_TOO_LARGE');
};
foreach([['version','groq-imported-review-20261111-all'],['source','MOCK_FIXTURE'],['service','ai_page_analysis'],
    ['billing_status','CHARGED'],['recommendations',[['service'=>'ai_mentions']]]] as [$k,$v]){
    $ordinary([$k=>$v]+$r);
}
foreach(['method','provider_execution','groq_import_receipt','suggestions'] as $field){
    $bad=$r;
    $bad['detail'][$field]=[];
    $ordinary($bad);
}
foreach(['extra_row','extra_citation','mismatched_host','url','private','over_input'] as $case){
    $bad=$r;
    $rows=&$bad['detail']['observations'];
    switch($case){
        case 'extra_row':$rows[]=$rows[0];$bad['metrics']['observations']++;break;
        case 'extra_citation':$rows[0]['citations'][]='https://other.example/';break;
        case 'mismatched_host':$rows[0]['citation_hosts'][0]='other.example';break;
        case 'url':$rows[0]['citations'][0]='file:///tmp/invalid';break;
        case 'private':$rows[0]['answer']='Injected';break;
        case 'over_input':
            foreach($rows as &$row)foreach($row['citations'] as &$url)$url.=str_repeat('z',100);
            unset($row,$url);
            break;
    }
    unset($rows);
    $ordinary($bad);
}
$reject(fn()=>Csv::render(['result'=>['service'=>'metadata','items'=>range(1,10500)]]),'REPORT_TOO_COMPLEX');
echo "PASS native AI mentions 100 × 50, complete formula-safe CSV, scoped storage, provider and input limits\n";
