<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
require_once __DIR__.'/support/PdfOrder.php';
require "tests/backlink_chain.php";
require "tests/backlink_integrity.php";
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
$total=0;
$cases=linkCases()+historyCases()+qualityCases()+patternCases()+publicationCases()+chainCases();
$cases['emptyInput']=[[]];$cases['emptyRows']=[['rows'=>[]]+linkChain(0)];unset($cases['emptyRows'][0]['publications'],$cases['emptyRows'][0]['link_history']);
$cases['large']=[largeBacklinks()];
$long=linkChain(0);$long['rows'][0]['source_url']='https://long.example/'.str_repeat('x',1800);$cases['long']=[$long];
foreach($cases as $name=>[$data]){
 foreach(['en','ru','ua'] as $lang){
 $r=Executor::run('backlinks',$data,7,$lang);
 $saved=['id'=>7,'created_at'=>'2026-12-18 00:00:00','result'=>$r];
 $file="{$argv[1]}/$name-$lang.pdf";
 file_put_contents($file,Pdf::render($saved,$lang));
 $pages=inspectCatalog($file,$lang,[]);
 $total+=$pages;
 }
}
echo "PASS Backlinks PDF ".(3*count($cases))." reports $total pages\n";
