<?php
declare(strict_types=1);
require_once 'src/ServiceWorkbench/Executor.php';
require_once 'src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Catalog,Executor,MetricText,Pdf,PdfText};
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
$fixture=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
$inputs=$fixture['inputs'];
foreach(['en','ru','uk'] as $lang){
    $context=['url'=>$fixture['url']];
    $base=Executor::run('page_seo',$inputs['page_seo'],7,$lang,$context);
    $context['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>$base];
    $context['records']=[['id'=>1,'service_id'=>'page_seo']];
    foreach(Catalog::all() as $id=>$definition){
        $result=Executor::run($id,$inputs[$id],7,$lang,$context);
        $saved=['id'=>516,'created_at'=>'2026-10-29 00:00:00','result'=>$result];
        $pdf=Pdf::render($saved,$lang);
        if($id==='reports')$saved=$context['report'];
        $r=\AIVisiory\ServiceWorkbench\GrowthPresentation::localize($saved['result'],$lang);
        $expected=['#'.$saved['id'],Catalog::title($r['service'],$lang),$saved['created_at']];
        if($r['url'])$expected[]=$r['url'];
        foreach($r['metric_provenance'] as $key=>$metric){
            $name=$key==='ctr'?'CTR':MetricText::name($key,MetricText::labels($lang)+\AIVisiory\ServiceWorkbench\PdfEvidenceLabels::labels($lang));
            $expected[]=$name.': '.PdfText::metric($key,$metric,$lang);
        }
        foreach($r['recommendations'] as $rec){
            $expected[]=$rec['problem'];
            $expected[]=$rec['recommended_fix'];
            foreach($rec['implementation_steps'] as $step)$expected[]=$step;
        }
        $name=$lang.'-'.$id;
        if(file_put_contents($argv[1].'/'.$name.'.pdf',$pdf)!==strlen($pdf))throw new RuntimeException('WRITE_FAILED');
        $manifest[$name]=$expected;
    }
}
echo json_encode($manifest,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
