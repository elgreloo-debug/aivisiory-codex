<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Catalog,Executor,View,Pdf};

$briefs=PHP_SAPI==='cli' && ($argv[1]??null)==='--brief-fixtures';
require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
$count=0;
$export=PHP_SAPI==='cli' && ($argv[1]??null)==='--html-fixtures';
foreach(['ru','uk','en'] as $lang){
    $context=['url'=>$fixture['url']];
    $base=Executor::run('page_seo',$fixture['inputs']['page_seo'],7,$lang,$context);
    $context['report']=['id'=>1,'created_at'=>'2026-12-21 00:00:00','result'=>$base];
    $context['records']=[['id'=>1,'service_id'=>'page_seo']];
    foreach(Catalog::all() as $id=>$definition){
        $result=Executor::run($id,$fixture['inputs'][$id],7,$lang,$context);
        $saved=['id'=>7,'created_at'=>'2026-12-21 00:00:00','result'=>$result];
        $guide=AIVisiory\ServiceWorkbench\ServiceJourney::group($id)
            ? AIVisiory\ServiceWorkbench\ServiceJourney::guide($result,$lang) : null;
        if($guide)$saved['journey']=$guide;
        $html=View::render($saved,$lang);
        $pdf=Pdf::render($saved,$lang);
        if($result['service']!==$id||$result['billing_status']!=='NOT_BILLABLE'
            ||$result['status']!=='PARTIAL'||trim(strip_tags($html))===''
            ||!mb_check_encoding($html,'UTF-8')||!str_starts_with($pdf,'%PDF-')
            ||!str_ends_with(rtrim($pdf),'%%EOF'))throw new RuntimeException($lang.' '.$id);
        if($briefs){
            echo json_encode([$lang,$id,$html,$guide],JSON_THROW_ON_ERROR)."\n";
        }
        if($export)echo json_encode([$lang,$id,$html],JSON_THROW_ON_ERROR)."\n";
        $count++;
    }
}
if($count!==117)throw new RuntimeException('Unexpected service count');
if(!$briefs && !$export)echo "PASS 117 partial reports (35 services + 4 modes, RU/UK/EN), HTML and PDF structure only\n";
