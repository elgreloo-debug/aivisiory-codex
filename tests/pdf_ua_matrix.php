<?php
declare(strict_types=1);
// Test-only specimens. Never copy these into customer report storage.
use AIVisiory\PageSet\PageSetPdf;
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
if(PHP_SAPI!=='cli'||$argc!==3||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
require_once __DIR__.'/../src/PageSet/PageSetPdf.php';
require_once __DIR__.'/support/PdfOrder.php';
require_once __DIR__.'/support/ServiceCases32.php';
$reference=$argv[2];
require __DIR__.'/pdf_ua_specimens.php';
$target=$argv[1];
foreach(['en','ru','uk','ua'] as $lang){
    $long='https://example.com/'.str_repeat('abc',650);
    file_put_contents("$target/$lang-a01.pdf",Pdf::a01(['title'=>'A01','lines'=>[$long,'Привіт · Ёж · 100%']],5,$lang));
    $graph=['id'=>17,'created_at'=>'2026-12-18','result'=>['source'=>'USER_SUPPLIED_PAGE_SET','internal_link_graph'=>['pages'=>2]]];
    file_put_contents("$target/$lang-graph.pdf",PageSetPdf::render($graph,$lang));
}
$cases=cases32();
foreach(['en','ru','ua'] as $lang){
    $ctx=['url'=>'https://example.org/page','records'=>[]];
    $ctx['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,$lang,$ctx)];
    foreach($cases as $name=>$data){
        [$id,$mode]=explode('/',$name);
        if($mode==='base')continue;
        $saved=['id'=>2,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run($id,$data,7,$lang,$ctx)];
        file_put_contents("$target/$lang-$id-$mode.pdf",Pdf::render($saved,$lang));
    }
}
// Reports are generated independently. Allow only run times and generated decline IDs to differ.
$normalized=static fn(string $s)=>preg_replace('/\b(\d{4}-\d\d-\d\d)T\d\d:\d\d:\d\d(?=Z\b|\+00:00\b)/','$1T[clock]',$s);
$seen=[];
foreach(['catalog'=>125,'extra'=>36] as $dir=>$count){
    $files=glob("$reference/$dir/*.pdf");
    pdfCheck(count($files)===$count,$dir);
    foreach($files as $original){
        $test=$target.'/'.basename($original);
        pdfCheck(!isset($seen[$test])&&is_file($test),$test);
        $seen[$test]=true;
        pdfCheck(str_contains(file_get_contents($original),'pdfuaid:part'),'missing customer PDF/UA declaration');
        pdfCheck(str_contains(file_get_contents($test),'pdfuaid:part'),'missing specimen marker');
        $text=pdfRead('pdftotext',$original);
        $actual=pdfRead('pdftotext',$test);
        if(str_contains(basename($test),'-decline_detection')){
            $pattern='/^ID: [0-9a-f]{32}$/m';
            $text=preg_replace($pattern,'ID: [run]',$text,-1,$a);
            $actual=preg_replace($pattern,'ID: [run]',$actual,-1,$b);
            pdfCheck($a===1&&$b===1,'decline ID');
        }
        pdfCheck(trim($text)!==''&&$normalized($actual)===$normalized($text),$test);
    }
}
pdfCheck(count(glob("$target/*.pdf"))===161,'unexpected files');
echo "PASS 161 test-only specimens matched extracted text except UTC clock and decline IDs. Manual acceptance still required.\n";
