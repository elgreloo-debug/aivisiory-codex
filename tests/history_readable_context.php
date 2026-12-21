<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonStore.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{DatasetComparison,DatasetComparisonStore,Executor,View,Pdf,ComparisonContextText};

function checkReadable(bool $ok,string $why):void {
    if(!$ok)throw new RuntimeException($why);
}
$data=json_decode(file_get_contents(__DIR__.'/fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);
$count=0;
foreach(['en'=>['Time zone','no','yes'],'ru'=>['Часовой пояс','нет','да'],
         'uk'=>['Часовий пояс','ні','так'],'ua'=>['Часовий пояс','ні','так']] as $lang=>[$zone,$no,$yes]){
    $format=new ComparisonContextText($lang);
    $filters=['query'=>'version 2.1','country'=>['DE','UA'],'url'=>'https://example.org/v1.2'];
    $label=$format->value($filters);
    foreach(['version 2.1','DE','UA','https://example.org/v1.2'] as $v)
        checkReadable(str_contains($label,$v),'filter value changed');
    checkReadable($format->value(false)===$no&&$format->value(true)===$yes,'boolean');
    checkReadable($format->value(0)==='0'&&$format->value(null)!=='0','null versus zero');
    checkReadable($format->value([])==='—','empty filter');
    foreach(['ga4'=>'Google Analytics 4','gsc'=>'Google Search Console'] as $service=>$provider){
        $sample=$data[$service];
        $left=Executor::run($service,$sample['baseline'],7)+['id'=>11];
        $right=Executor::run($service,$sample['current'],7)+['id'=>12];
        $comparison=DatasetComparison::compare($left,$right,['url']);
        $before=serialize($comparison);
        $record=DatasetComparisonStore::record($comparison,7,$lang);
        checkReadable(serialize($comparison)===$before,'source modified');
        $html=html_entity_decode(strip_tags(View::render($record,$lang)),ENT_QUOTES,'UTF-8');
        $pdf=PdfUnicodeText::extract(Pdf::render($record,$lang));
        foreach(['html'=>$html,'pdf'=>$pdf] as $mode=>$text){
            $flat=preg_replace('/\s+/u','',$text);
            $tokens=[$provider,$zone,$sample['baseline']['_source_context']['property'],'Europe/Kyiv'];
            foreach(['baseline','current'] as $side)$tokens[]=$sample[$side]['start'].'–'.$sample[$side]['end'];
            foreach($tokens as $token)
                checkReadable(str_contains($flat,preg_replace('/\s+/u','',$token)),"missing $mode $lang $token");
            foreach(['"sampled":','"start":','"timezone":','SUPPLIED_RANGE','SUPPLIED_DATE_RANGE','"filters":'] as $key)
                checkReadable(!str_contains($flat,$key),"raw metadata $mode $lang $key");
            $count++;
        }
    }
}
echo "PASS $count readable HTML and PDF contexts, intact periods, missing data and literal filters\n";
