<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison,View,Pdf};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';

function pilotAssert(bool $ok,string $why):void {
    if(!$ok)throw new RuntimeException($why);
}
foreach(['en','ru','ua'] as $lang)foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin){
    $series=[];
    foreach([80=>1,81=>0] as $current=>$alerts){
        $data=['history'=>[['date'=>'2026-03-28','value'=>100],['date'=>'2026-03-29','value'=>$current]],
            'content_context'=>['page_url'=>'https://example.org/article','metric'=>'clicks','unit'=>'count',
                'timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],
            '_source_context'=>['provider'=>'USER_DECLARED','property'=>'example.org','timezone'=>'Europe/Kyiv',
                'filters'=>[],'dimensions'=>['date','page'],'complete'=>true,'sampled'=>false]];
        if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;
        $case="$lang $origin $current";
        $r=Executor::run('decline_detection',$data,7,$lang);
        pilotAssert($r['source']===$origin&&$r['metrics']['alerts']===$alerts&&count($r['detail']['alerts'])===$alerts,"$case threshold");
        $saved=['id'=>77,'created_at'=>'2026-03-30 00:00:00','result'=>$r];
        $before=serialize($saved);
        $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $pdf=PdfUnicodeText::extract(Pdf::render($saved,$lang));
        foreach(['html'=>$html,'pdf'=>$pdf] as $type=>$text){
            $flat=preg_replace('/[\s\p{Z}]+/u','',$text);
            pilotAssert(str_contains($flat,'100→80(-20%)')===($alerts===1),"$case $type threshold");
            pilotAssert(str_contains($flat,'https://example.org/article'),"$case $type page");
        }
        pilotAssert($before===serialize($saved),"$case changed report");
        $series[]=$r;
    }
    $other=$data;
    $other['_source_context']['property']='other.example.org';
    $different=Executor::run('decline_detection',$other,7,$lang);
    $cmp=ReportComparison::compare($series[0],$different);
    pilotAssert($cmp['status']==='INCOMPARABLE'&&!$cmp['changes'],"$lang $origin cross-property");
    echo "PASS $lang $origin 100 to 80/81 and different property\n";
}
