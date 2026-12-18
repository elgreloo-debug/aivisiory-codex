<?php
declare(strict_types=1);
// Run from the repository root. Fixtures only. No customer records or network.
if(PHP_SAPI!=='cli')exit(77);
require_once 'src/ServiceWorkbench/Executor.php';
require_once 'src/ServiceWorkbench/View.php';
require_once 'src/ServiceWorkbench/Pdf.php';
require_once 'tests/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Catalog,Executor,ReportComparison,ComparisonPresentation,View,Pdf};
function compactPdfText(string $s):string{return preg_replace('/\s+/u','',$s);}
$f=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
$inputs=$f['inputs'];
foreach(['en','ru','ua'] as $lang){
    $ctx=['url'=>$f['url']];
    $ctx['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$inputs['page_seo'],7,$lang,$ctx)];
    $ctx['records']=[['id'=>1,'service_id'=>'page_seo']];
    foreach(array_keys(Catalog::all()) as $id){
        $result=Executor::run($id,$inputs[$id],7,$lang,$ctx);
        $saved=['id'=>516,'created_at'=>'2026-10-29 00:00:00','result'=>$result];
        $target=&$saved['result'];
        if($id==='reports')$target=&$saved['result']['detail']['report']['result'];
        $baseline=$target;
        foreach(['same','different-project'] as $case){
            $other=$baseline;
            if($case!=='same')$other['project_id']=888;
            $cmp=ReportComparison::compare($baseline,$other);
            $key="$lang $id $case";
            if($case!=='same'&&($cmp['status']!=='INCOMPARABLE'||$cmp['changes']))throw new RuntimeException($key);
            $target['detail']['metric_comparison']=$cmp;
            $html=compactPdfText(html_entity_decode(strip_tags(View::render($id==='reports'?$saved['result']['detail']['report']:$saved,$lang)),ENT_QUOTES,'UTF-8'));
            $pdf=compactPdfText(PdfUnicodeText::extract(Pdf::render($saved,$lang)));
            $expected=[ComparisonPresentation::state($cmp['status'],$lang)];
            if(!empty($cmp['reason']))$expected[]=ReportComparison::reasonText($cmp['reason'],$lang);
            foreach($cmp['not_measured'] as $row)$expected[]=ReportComparison::reasonText($row['reason'],$lang);
            foreach($expected as $value)foreach(['HTML'=>$html,'PDF'=>$pdf] as $format=>$text){
                if($value===''||!str_contains($text,compactPdfText($value)))throw new RuntimeException("$key $format $value");
            }
            echo "$key ".$cmp['status'].' '.($cmp['reason']??'-')."\n";
        }
        unset($target);
    }
}
