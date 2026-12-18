<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/ServiceCases32.php';
require_once __DIR__.'/support/PdfOrder.php';
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
$cases=cases32();
$pages=$files=0;
foreach(['en','ru','ua'] as $lang){
    $ctx=['url'=>'https://example.org/page','records'=>[]];
    $ctx['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,$lang,$ctx)];
    foreach($cases as $name=>$data){
        [$id,$mode]=explode('/',$name);
        if($mode==='base')continue;
        $saved=['id'=>2,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run($id,$data,7,$lang,$ctx)];
        $file="$argv[1]/$lang-$id-$mode.pdf";
        $bytes=Pdf::render($saved,$lang);
        pdfCheck(file_put_contents($file,$bytes)===strlen($bytes),$name);
        $pages+=inspectCatalog($file,$lang,['#2',$saved['created_at']]);
        $text=pdfRead('pdftotext',$file);
        pdfCheck(!preg_match('/\b[a-z]+(?:_[a-z]+)+\b/',$text),"$name $lang raw field in controlled fixture");
        $labels=[
            'monitoring/schedule'=>['Configured rules','Настроенные правила','Налаштовані правила'],
            'technical_seo/site_graph'=>['Minimum depth','Минимальная глубина','Мінімальна глибина'],
            'technical_seo/url_inventory'=>['Record numbers','Номера записей','Номери записів'],
            'pagespeed/lab'=>['Lighthouse performance','Производительность Lighthouse','Продуктивність Lighthouse']
        ];
        if(isset($labels[$name]))pdfCheck(str_contains(pdfCompact($text),pdfCompact($labels[$name][array_search($lang,['en','ru','ua'],true)])),"$name $lang label");
        $files++;
    }
}
pdfCheck($files===36,'additional modes');
echo "PASS $files additional PDF files, $pages pages, bounds, localized footers, content and tagged order\n";
