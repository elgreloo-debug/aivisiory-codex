<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor as E,Pdf,DeclinePdfSections as D};
$n=0;$sizes=[];function compactc(bool $v):void{global $n;if(!$v)throw new RuntimeException('compact '.$n);$n++;}
$c=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
$h=[];for($i=0;$i<12;$i++)$h[]=['date'=>'2026-01-'.str_pad((string)($i+1),2,'0',STR_PAD_LEFT),'value'=>4096/(2**$i)];
foreach(['en','ru','uk','ua'] as $lang){$r=E::run('decline_detection',['history'=>$h,'content_context'=>$c],7,$lang);$before=serialize($r);compactc(D::supports($r));$lines=D::lines($r,$lang);compactc(!str_contains(implode('\n',$lines),$c['page_url']));$saved=['id'=>1,'created_at'=>'2026-11-15 00:00:00','result'=>$r];$pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);compactc(substr_count($text,$c['page_url'])===1);foreach($r['recommendations'] as $rec)compactc(str_contains($text,$rec['recommendation_id']));compactc(str_contains($text,'2026-01-02')&&str_contains($text,'2026-01-12'));compactc(serialize($r)===$before);$sizes[$lang]=strlen($pdf);}
echo json_encode(['status'=>'PASS','checks'=>$n,'pdf_bytes'=>$sizes,'scope'=>'Shared content printed once,all finding IDs and endpoints retained,no mutation;not visual/manual acceptance']).PHP_EOL;
