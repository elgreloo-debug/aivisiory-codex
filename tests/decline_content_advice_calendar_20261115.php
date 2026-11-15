<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/View.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor as E,View,Pdf};
$history=[['date'=>'2026-03-28','value'=>100],['date'=>'2026-03-29','value'=>50]];$context=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$n=0;
foreach(['en','ru','uk','ua'] as $lang){
 $need=match($lang){'ru'=>'последовательные полные календарные дни','uk','ua'=>'послідовні повні календарні дні',default=>'consecutive complete calendar days'};
 $legacy=match($lang){'ru'=>'Интервал между датами в календарных днях: 1. При пропусках сравниваются только наблюдаемые точки, без ежедневной интерполяции.','uk','ua'=>'Інтервал між датами в календарних днях: 1. За наявності пропусків порівнюються лише спостережувані точки, без щоденної інтерполяції.',default=>'Calendar-day interval: 1. Gaps compare observed endpoints only, without daily interpolation.'};
 foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin){$data=['history'=>$history,'content_context'=>$context];if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;$r=E::run('decline_detection',$data,7,$lang);$rec=$r['recommendations'][0];$step=$rec['implementation_steps'][1];
  if(!str_contains($step,$need)||!str_contains($step,'23')||!str_contains($step,'25')||$step===$legacy)throw new RuntimeException('CONTENT_CALENDAR_ADVICE');$n++;
  if($r['metrics']['alerts']!==1||$r['detail']['alerts'][0]['change_percent']!=-50||$rec['evidence']['observations']['content_context']!==$context||$r['detail']['data_quality']['independently_verified']!==false)throw new RuntimeException('SEMANTICS_OR_PROVENANCE_CHANGED');$n++;
  $saved=['id'=>1,'created_at'=>'2026-11-15 00:00:00','result'=>$r];$before=serialize($saved);$html=View::render($saved,$lang);$text=PdfUnicodeText::extract(Pdf::render($saved,$lang));$norm=static fn($v)=>preg_replace('/\s+/u',' ',trim($v));
  if(!str_contains(html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8'),$need)||!str_contains($norm($text),$norm($step)))throw new RuntimeException('ADVICE_PRESENTATION');$n++;
  if(serialize($saved)!==$before)throw new RuntimeException('HISTORY_MUTATED');$n++;
  unset($data['content_context']);$generic=E::run('decline_detection',$data,7,$lang);if($generic['recommendations'][0]['implementation_steps'][1]!==$legacy)throw new RuntimeException('GENERIC_ADVICE_CHANGED');$n++;
 }
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Content-specific calendar advice EN/RU/UK/UA,both origins,actual HTML/PDF text;generic wording and stored input preserved']).PHP_EOL;
