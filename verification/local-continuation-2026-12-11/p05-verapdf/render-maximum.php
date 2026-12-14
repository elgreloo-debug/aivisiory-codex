<?php
declare(strict_types=1);
require_once getcwd().'/src/ServiceWorkbench/Executor.php';
require_once getcwd().'/src/ServiceWorkbench/Pdf.php';
require_once getcwd().'/tests/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
$out=$argv[1]??'';if(!is_dir($out)||is_link($out))throw new RuntimeException('OUTPUT_REQUIRED');
$prefix='https://example.com/';$url=$prefix.str_repeat('a',2048-strlen($prefix));$history=[];$day=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$value=9007199254740991;
for($i=0;$i<365;$i++){$history[]=['date'=>$day->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$value];$value=$value>0?floor($value/2):9007199254740991;}
$data=['history'=>$history,'content_context'=>['page_url'=>$url,'metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],'_input_origin'=>'USER_IMPORTED'];
foreach(['en','ru','ua'] as $lang){
 $r=Executor::run('decline_detection',$data,7,$lang);
 if($r['metrics']['alerts']!==358||count($r['recommendations'])!==358)throw new RuntimeException('LITERAL_MAXIMUM_COUNTS');
 $pdf=Pdf::render(['id'=>1,'created_at'=>'2026-11-17 00:00:00','result'=>$r],$lang);
 file_put_contents($out.'/maximum-'.$lang.'.pdf',$pdf);
}
