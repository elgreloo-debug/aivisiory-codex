<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonStore.php';
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonView.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{DatasetComparison,DatasetComparisonStore,DatasetComparisonView,Executor,View,Pdf};

$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);
$options=['query','url','device','country','query,url','query,device','query,country','url,device','url,country',
    'device,country','query,url,device','query,url,country','query,device,country','url,device,country','query,url,device,country'];
// Preserve periods in literal keys even when the measurement is unavailable.
foreach (['ru','en','uk','ua'] as $lang) {
    $label='{"query":"version 2.1","url":"https://example.org/a.b"} :: CTR';
    foreach ([$label, 'URL — https://example.org/a.b · CTR'] as $key) {
        $row=['metric'=>$key,'reason'=>'NOT_MEASURED','unit'=>'ratio'];
        if ($key!==$label) $row['grouped']=true;
        foreach (['measurement','missing'] as $method) {
            $line=AIVisiory\ServiceWorkbench\ComparisonPresentation::$method($row,$lang);
            if (!str_starts_with($line,$key)) throw new RuntimeException('Changed literal dimension');
        }
    }
}
$count=0;
foreach (['ru','en','uk','ua'] as $lang) {
    $html=DatasetComparisonView::render($lang);
    preg_match_all('~<option value="([^"]+)">([^<]+)</option>~u',$html,$matches);
    $expected=[...$options,'channel','url,channel','__metrics'];
    $actual=$matches[1];
    sort($expected);
    sort($actual);
    if ($actual!==$expected||count(array_unique($matches[2]))!==count($expected)) throw new RuntimeException('Incomplete comparison menu '.$lang);
    foreach (['gsc','gsc_queries','ga4'] as $service) {
        $data=$fixtures[$service==='ga4'?'ga4':'gsc'];
        $left=Executor::run($service,$data['baseline'],7)+['id'=>11];
        $right=Executor::run($service,$data['current'],7)+['id'=>12];
        foreach ($service==='ga4'?['url','channel','url,channel']:$options as $choice) {
            $dims=explode(',',$choice);
            $comparison=DatasetComparison::compare($left,$right,$dims);
            if (!$comparison['groups']||$comparison['dimensions']!==$dims) throw new RuntimeException('Missing comparison '.$choice);
            $record=DatasetComparisonStore::record($comparison,7,$lang);
            $html=html_entity_decode(strip_tags(View::render($record,$lang)),ENT_QUOTES,'UTF-8');
            $pdf=PdfUnicodeText::extract(Pdf::render($record,$lang));
            foreach (['HTML'=>$html,'PDF'=>$pdf] as $type=>$text) {
                $normalized=preg_replace('/\s+/u','',$text);
                foreach ($comparison['groups'] as $row) {
                    $labels=match($lang){
                        'ru'=>['Запрос','URL','Устройство','Страна','Канал'],
                        'uk','ua'=>['Запит','URL','Пристрій','Країна','Канал'],
                        default=>['Query','URL','Device','Country','Channel']
                    };
                    $names=array_combine(['query','url','device','country','channel'],$labels);
                    $pieces=[];
                    foreach($row['dimensions'] as $key=>$value)$pieces[]=$names[$key].' — '.$value;
                    $key=implode(' · ',$pieces);
                    if(str_contains($normalized,json_encode($row["dimensions"],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))) throw new RuntimeException("Raw dimensions in $type");
                    if (!str_contains($normalized,preg_replace('/\s+/u','',$key))) throw new RuntimeException("Lost $type group $service $lang $choice");
                }
            }
            ++$count;
        }
    }
}
echo "PASS $count HTML and PDF grouped comparisons, all GSC and GA4 choices in 4 locale codes\n";
