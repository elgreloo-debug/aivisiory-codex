<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
require_once __DIR__.'/../src/Services/LocalDataProcessors.php';
use AIVisiory\Services\LocalPageAnalyzer as Page;
use AIVisiory\Services\LocalDataProcessors as Data;
$results=[];
foreach([
 'duplicate robots'=>['<meta name="robots" content="index"><meta name="robots" content="noindex">',true],
 'googlebot restriction'=>['<meta name="robots" content="index"><meta name="GoogleBot" content="none">',true],
 'positive directives'=>['<meta name="robots" content="index,follow">',false],
 'substring safe'=>['<meta name="robots" content="noindexing">',false],
] as $name=>[$head,$expected]){
 $r=Page::run('indexability',['url'=>'https://example.com/','html'=>'<html><head>'.$head.'</head><body><h1>Test</h1></body></html>']);
 $actual=in_array('NOINDEX_META',array_column($r['findings'],'code'),true);
 if($actual!==$expected)throw new RuntimeException($name);
 $results[]=['test'=>$name,'status'=>'PASS'];
}
foreach([[3.99,false],[4,true],[20,true],[20.01,false]] as [$position,$expected]){
 $r=Data::run('ranking_opportunities',['gsc_metrics'=>[['query'=>'boundary','clicks'=>1,'impressions'=>100,'position'=>$position]]]);
 if((count($r['result']['opportunities'])===1)!==$expected)throw new RuntimeException('position '.$position);
 $results[]=['test'=>'position '.$position,'status'=>'PASS'];
}
echo json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
