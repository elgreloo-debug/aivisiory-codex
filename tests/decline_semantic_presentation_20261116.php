<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/decline_semantic_extension_20261116.json'),true,64,JSON_THROW_ON_ERROR);$n=0;$profiles=[];
function presentation(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;}
foreach($f['cases'] as $c){if(!in_array($c['id'],['safe_integer_below_threshold','zeros_recovery'],true))continue;
 foreach(['en','ru','ua'] as $lang){
  $context=['page_url'=>'https://example.com/semantic-presentation','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$history=[];
  foreach($c['dates'] as $i=>$date)$history[]=['date'=>$date,'value'=>$c['values'][$i]];
  $r=Executor::run('decline_detection',['history'=>$history,'content_context'=>$context],7,$lang);$saved=['id'=>1,'created_at'=>'2026-11-16 00:00:00','result'=>$r];
  $html=View::render($saved,$lang);$plain=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');$pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);
  foreach([$plain,$text] as $k=>$output){$label=$c['id'].'/'.$lang.'/'.$k;
   presentation(str_contains($output,$context['page_url']),$label.'/identity');
   presentation(str_contains($output,'UTC'),$label.'/timezone');
   foreach($c['indices'] as $j=>$i){
    foreach([$c['dates'][$i-1],$c['dates'][$i],(string)$c['values'][$i-1],(string)$c['values'][$i]] as $literal)presentation(str_contains($output,$literal),$label.'/literal');
   }
   $disclaimer=match($lang){'ru'=>'подлинность не проверена','ua'=>'справжність не перевірено',default=>'authenticity is unverified'};
   presentation(str_contains($output,$disclaimer),$label.'/unverified-source');
   if($r['recommendations']){
    $scope=match($lang){'ru'=>'для той же страницы и метрики','ua'=>'для тієї самої сторінки й метрики',default=>'for the same page and metric'};
    presentation(str_contains(preg_replace('/\s+/u',' ',$output),$scope),$label.'/recheck-binding');
   }
  }
  presentation($saved['result']===$r,$c['id'].'/'.$lang.'/render-does-not-mutate');
  $profiles[]=['case'=>$c['id'],'locale'=>$lang,'html_bytes'=>strlen($html),'pdf_bytes'=>strlen($pdf),'pdf_sha256'=>hash('sha256',$pdf)];
 }
}
echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'Two new semantic boundary examples through actual HTML and PDF Unicode extraction;not visual/manual/PDF-UA acceptance','database_writes'=>0,'provider_calls'=>0]).PHP_EOL;
