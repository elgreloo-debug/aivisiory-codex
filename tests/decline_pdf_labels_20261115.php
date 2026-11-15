<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor as E,Pdf};
$n=0;$c=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$h=[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]];
foreach(['en','ru','uk','ua'] as $lang){$r=E::run('decline_detection',['history'=>$h,'content_context'=>$c],7,$lang);$text=PdfUnicodeText::extract(Pdf::render(['id'=>1,'created_at'=>'2026-11-15 00:00:00','result'=>$r],$lang));foreach(['ISSUE','SERVICE_OPPORTUNITY','comparison days','previous date','change percent'] as $raw){if(str_contains($text,$raw))throw new RuntimeException('technical label '.$lang.' '.$raw);$n++;}$labels=match($lang){'ru'=>['Предыдущая дата','Изменение: -20%','Требует проверки'],'uk','ua'=>['Попередня дата','Зміна: -20%','Потребує перевірки'],default=>['Previous date','Change: -20%','Needs review']};foreach($labels as $label){if(!str_contains($text,$label))throw new RuntimeException('missing localized evidence '.$lang);$n++;}}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual PDF Unicode evidence labels,percentage and review status EN/RU/UK/UA']).PHP_EOL;
