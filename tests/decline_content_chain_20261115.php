<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$n=0;function chain(bool $b):void{global $n;if(!$b)throw new RuntimeException('chain check '.$n);$n++;}
$c=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
$d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>$c];
foreach(['en','ru','uk','ua'] as $lang){
 $r=Executor::run('decline_detection',$d,7,$lang);$saved=['id'=>1,'created_at'=>'2026-11-15 00:00:00','result'=>$r];
 chain($r['detail']['alerts'][0]['content_context']===$c);
 chain(str_contains($r['recommendations'][0]['problem'],$c['page_url']));
 chain($r['recommendations'][0]['evidence']['observations']['content_context']===$c);
 $html=View::render($saved,$lang);chain(str_contains($html,'https://example.com/article'));chain(str_contains($html,'Europe/Kyiv'));
 $pdf=Pdf::render($saved,$lang);chain(str_starts_with($pdf,'%PDF-'));chain(strlen($pdf)>1000);$text=PdfUnicodeText::extract($pdf);chain(str_contains($text,$c['page_url']));chain(str_contains($text,'Europe/Kyiv'));
 $r2=Executor::run('decline_detection',$d,7,$lang);chain($r2['detail']===$r['detail']);
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Content identity in observations,recommendation,HTML,PDF generation and repeat;no visual/manual PDF acceptance']).PHP_EOL;
