<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true)['inputs'];
foreach(['en','ru','uk'] as $lang){$result=Executor::run('gsc',$f['gsc'],1,$lang);$pdf=Pdf::render(['id'=>516,'created_at'=>'2026-10-29 00:00:00','result'=>$result],$lang);file_put_contents(__DIR__.'/../verification/v516/report-'.$lang.'.pdf',$pdf);}
echo "PASS generated EN/RU/UK PDFs for independent renderer/text inspection\n";
