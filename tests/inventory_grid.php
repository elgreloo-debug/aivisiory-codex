<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,ReportDetailGrid,ReportBudget,CompactServiceResponse,View};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';
$verify=static function(bool $pass,string $why):void{if(!$pass)throw new RuntimeException($why);};
$run=static fn($rows)=>['id'=>29,'service_id'=>'technical_seo','created_at'=>'2026-12-01 00:00:00',
    'result'=>Executor::run('technical_seo',['url_inventory'=>['root'=>'https://example.org/','inventory_complete'=>false,
        'observed_at'=>'2026-12-01T00:00:00Z','records'=>$rows]],1)];
$compact=static fn($s)=>CompactServiceResponse::prepare($s,'compact');
foreach([0,1,2,20,21,25,26,5000] as $size){
    $saved=$run(array_fill(0,$size,['url'=>'https://example.org/path#fragment']));
    $ui=$compact($saved);
    $verify(ReportDetailGrid::eligible($saved)===($size>1),'eligibility');
    if($size<2){
        $verify($ui===$saved&&$ui['result']['checks'][0]['status']==='NOT_MEASURED','no unsupported claim');
        continue;
    }
    $verify($ui['detail_grid']['count']===$size-1&&!str_contains(json_encode($ui),'/path'),'unbounded positions');
    $verify($saved['result']['detail']['duplicate_addresses'][0]['record_numbers']===range(1,$size),'all positions');
    $verify(CompactServiceResponse::prepare($saved,null)===$saved,'original');
}
$rows=[];
for($i=0;$i<26;$i++)$rows[]=$rows[]=['url'=>'https://example.org/a'.sprintf('%02d',$i)];
$cases=[$saved,$run($rows)];
foreach($cases as $saved){
    $old=$saved;
    $old['result']['version']='technical-seo-20261106-p0';
    unset($old['result']['detail']['duplicate_addresses']);
    foreach(['en'=>'examples only','ru'=>'только примеры','uk'=>'лише приклади'] as $lang=>$warning){
        $html=View::render($old,$lang);
        $verify(!ReportDetailGrid::eligible($old)&&$compact($old)===$old&&str_contains($html,$warning),'historical notice '.$lang);
        $verify(!str_contains(View::render($saved,$lang),$warning),'current format');
    }
}
foreach(['url','origin','index','order','preview','factor','version','service','count','provider','scope'] as $case){
    $bad=$saved;
    $d=&$bad['result']['detail'];
    switch($case){
        case 'url':$d['duplicate_addresses'][25]['normalized_url']='javascript:bad';break;
        case 'origin':$d['duplicate_addresses'][25]['normalized_url']='https://foreign.example/a25';break;
        case 'index':$d['duplicate_addresses'][25]['record_numbers'][0]=49;break;
        case 'order':$d['duplicate_addresses'][25]['record_numbers']=[52,51];break;
        case 'preview':$d['inventory']['examples'][0]['normalized_url']='https://example.org/other';break;
        case 'factor':$bad['result']['checks'][0]['code']='A11';break;
        case 'version':$bad['result']['version']='technical-seo-20261106-p0';break;
        case 'service':$bad['result']['service']='page_seo';break;
        case 'count':$d['metrics']['observed_duplicate_occurrences']=100;break;
        case 'provider':$d['provider_execution']=[];break;
        case 'scope':$d['scope']='other';break;
    }
    unset($d);
    $verify(!ReportDetailGrid::eligible($bad)&&$compact($bad)===$bad&&
        ReportBudget::limit('technical_seo',$bad['result'])===ReportBudget::DEFAULT_BYTES,$case);
}
$verify(ReportBudget::limit('technical_seo',$saved['result'],true)===ReportBudget::DEFAULT_BYTES,'provider budget');
echo "PASS A14 0 to 5000 rows, full positions, 2 historical limits, 3 languages, 11 malformed cases and provider isolation\n";
