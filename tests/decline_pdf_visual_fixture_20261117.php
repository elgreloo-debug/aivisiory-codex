<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
$out=$argv[1]??'';if(!preg_match('~^verification/[a-z0-9-]+$~D',$out)||!is_dir($out)||file_exists($out.'/maximum-ru.pdf'))throw new RuntimeException('NEW_VERIFICATION_OUTPUT_REQUIRED');
$prefix='https://example.com/';$url=$prefix.str_repeat('a',2048-strlen($prefix));$history=[];$day=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$value=9007199254740991;
for($i=0;$i<365;$i++){$history[]=['date'=>$day->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$value];$value=$value>0?floor($value/2):9007199254740991;}
$data=['history'=>$history,'content_context'=>['page_url'=>$url,'metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],'_input_origin'=>'USER_IMPORTED'];
$r=Executor::run('decline_detection',$data,7,'ru');if($r['metrics']['alerts']!==358||count($r['recommendations'])!==358)throw new RuntimeException('LITERAL_MAXIMUM_COUNTS');
$pdf=Pdf::render(['id'=>1,'created_at'=>'2026-11-17 00:00:00','result'=>$r],'ru');$text=PdfUnicodeText::extract($pdf);
if(!str_contains($text,'2024-12-30')||!str_contains(preg_replace('/\s+/u',' ',$text),'Подлинность и актуальность источника не подтверждены.'))throw new RuntimeException('LAST_DATE_OR_LIMIT_LOST');
file_put_contents($out.'/maximum-ru.pdf',$pdf);file_put_contents($out.'/unicode.txt',$text);
echo json_encode(['status'=>'PASS','points'=>365,'alerts'=>358,'recommendations'=>358,'url_bytes'=>strlen($url),'pdf_bytes'=>strlen($pdf),'scope'=>'Single RU maximum-shaped content report for selected page visual/layout review;not all report variants/PDFUA/full service acceptance']).PHP_EOL;
