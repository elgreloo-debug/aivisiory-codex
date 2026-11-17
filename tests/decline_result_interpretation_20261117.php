<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$n=0;$profiles=[];$pdfs=0;
function interpretation(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
// Literal expectations show why a zero alert count cannot mean no overall decline.
$cases=[['overall-drop-no-adjacent-alert',[100,85,72,61],false,0,0],['observed-drop',[100,80],false,1,1],['sampled-drop',[100,80],true,1,0]];
$phrases=['en'=>['No alerts does not rule out an overall decline','content quality or a successful fix','Source authenticity and freshness are unverified'], 'ru'=>['Отсутствие сигналов не исключает общего снижения','качество контента или успешное исправление','Подлинность и актуальность источника не подтверждены'], 'ua'=>['Відсутність сигналів не виключає загального зниження','якість контенту або успішне виправлення','Справжність і актуальність джерела не підтверджені']];
foreach(['en','ru','ua'] as $lang)foreach([false,true] as $content)foreach([false,true] as $imported)foreach($cases as [$name,$values,$sampled,$alerts,$advice]){
 $data=['history'=>[],'_source_context'=>['sampled'=>$sampled]];foreach($values as $i=>$v)$data['history'][]=['date'=>'2026-01-0'.($i+1),'value'=>$v];
 if($content)$data['content_context']=['page_url'=>'https://example.com/interpretation','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($imported)$data['_input_origin']='USER_IMPORTED';
 $r=Executor::run('decline_detection',$data,7,$lang);interpretation($r['metrics']['alerts']===$alerts&&count($r['recommendations'])===$advice,'literal observations/advice '.$name);interpretation($r['status']==='PARTIAL','not full accepted or healthy');interpretation($r['source']===($imported?'USER_IMPORTED':'USER_SUPPLIED_DATA'),'origin retained');
 $saved=['id'=>1,'created_at'=>'2026-11-17 00:00:00','result'=>$r];$text=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 foreach($phrases[$lang] as $phrase){interpretation(str_contains(implode(' ',$r['limits']),$phrase),'result scope '.$name);interpretation(str_contains($text,$phrase),'HTML scope '.$name);}
 if($content&&$imported&&$name==='overall-drop-no-adjacent-alert'){
  $pdf=Pdf::render($saved,$lang);$pdfText=preg_replace('/\s+/u',' ',PdfUnicodeText::extract($pdf));
  foreach($phrases[$lang] as $phrase)interpretation(str_contains($pdfText,$phrase),'PDF empty-signal scope '.$lang);$pdfs++;
 }
 $profiles[]=['lang'=>$lang,'content'=>$content,'imported'=>$imported,'case'=>$name];
}
// Decline-only presentation must not add interpretation to unrelated services.
$r=Executor::run('action_plan',[],7,'en');interpretation(!str_contains(implode(' ',$r['limits']),'No alerts does not rule out'),'scope is service-specific');
echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>count($profiles),'targeted_pdf_exports'=>$pdfs,'scope'=>'Literal no-alert cumulative decline/positive/sampled cases across2branches2origins3locales;result+HTML and3actualPDFtext exports;not visual/PDFUA/fullP05 acceptance']).PHP_EOL;
