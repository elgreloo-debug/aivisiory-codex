<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../tests/support/Brief33.php';
require_once __DIR__.'/../../tests/support/PdfOrder.php';
foreach(['en','ru','ua'] as $lang)foreach(brief33() as $name=>$input){
    $r=Executor::run(str_starts_with($name,"images")?"images":"internal_links",$input,7,$lang,['url'=>"https://example.org/page"]);
    $file="$argv[1]/$lang-$name.pdf";
    file_put_contents($file,Pdf::render(['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$r],$lang));
    $count=inspectCatalog($file,$lang,["#42",str_starts_with($name,"images")?"B14":"B25"]);
    echo basename($file).' '.$count.' '.hash_file('sha256',$file)."\n";
}
