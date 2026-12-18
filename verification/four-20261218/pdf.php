<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../tests/support/Four33.php';
require_once __DIR__.'/../../tests/support/PdfOrder.php';
foreach(['en','ru','ua'] as $lang)foreach(four33() as $name=>$input){
    $r=Executor::run(isset($input["html"])?"broken_links":"technical_seo",$input,7,$lang,['url'=>"https://example.org/page"]);
    $file="$argv[1]/$lang-$name.pdf";
    file_put_contents($file,Pdf::render(['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$r],$lang));
    $count=inspectCatalog($file,$lang,["#42",isset($input["html"])?"E08":(isset($input["site_graph"])?"A30":"A14")]);
    echo basename($file).' '.$count.' '.hash_file('sha256',$file)."\n";
}
