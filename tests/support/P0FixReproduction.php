<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$url='https://example.org/a';$data=['html'=>'<html><head><title>Example</title></head><body><h1>Example</h1></body></html>'];$b=E::run('page_seo',$data,71,'en',['url'=>$url]);$r=E::run('fix_verification',$data+['report_id'=>1],71,'en',['url'=>$url,'report'=>['result'=>$b]]);echo json_encode(['baseline_version'=>$b['version'],'fix_version'=>$r['version'],'comparison'=>$r['detail']['metric_comparison']]).PHP_EOL;
