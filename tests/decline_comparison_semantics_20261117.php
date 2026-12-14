<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,SavedMetricComparison as C,View,Pdf};
$n=0;
function semanticComparison(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function seriesInput(string $start,array $values,string $metric='clicks'):array{
 $date=new DateTimeImmutable($start,new DateTimeZone('UTC'));$history=[];
 foreach($values as $i=>$v)$history[]=['date'=>$date->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$v];
 return ['history'=>$history,'content_context'=>['page_url'=>'https://example.com/article','metric'=>$metric,'unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],'_source_context'=>['property'=>'example.com','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false]];
}
foreach(['en','ru','ua'] as $lang){
 $missing=Executor::run('decline_detection',[],7,$lang);$missing['id']=3;
 $zero=Executor::run('decline_detection',seriesInput('2026-02-01',[0,0]),7,$lang);$zero['id']=4;
 $zeroAgain=Executor::run('decline_detection',seriesInput('2026-03-01',[0,0]),7,$lang);$zeroAgain['id']=5;
 $cmp=C::compare($zero,$zeroAgain,['metric'=>'alerts']);
 $change=$cmp['groups'][0]['change']??null;
 semanticComparison($cmp['status']==='COMPARABLE'&&$change['before']===0&&$change['after']===0&&$change['change']==='UNCHANGED','zero alerts remain measured');
 foreach([[$missing,$zero],[$zero,$missing]] as [$beforeReport,$afterReport]){
  $cmp=C::compare($beforeReport,$afterReport,['metric'=>'alerts']);
  semanticComparison($cmp['status']==='INCOMPARABLE'&&$cmp['groups']===[],'missing reports do not create a delta');
  semanticComparison($cmp['reason']==='NO_COMPARABLE_METRICS','missing observations explain unavailable comparison');
  $record=C::record($cmp,7,$lang);
  $reason=\AIVisiory\ServiceWorkbench\ReportComparison::reasonText('NO_COMPARABLE_METRICS',$lang);
  $text=html_entity_decode(strip_tags(View::render($record,$lang)),ENT_QUOTES,'UTF-8');
  semanticComparison(str_contains($text,$reason),'HTML explains missing measurement');
  $pdf=preg_replace('/\s+/u',' ',PdfUnicodeText::extract(Pdf::render($record,$lang)));
  semanticComparison(str_contains($pdf,$reason),'PDF explains missing measurement');
 }
 $otherProject=$missing;$otherProject['project_id']=8;
 semanticComparison(C::compare($otherProject,$zero)['reason']==='IDENTITY_MISMATCH','project mismatch still rejects comparison');
 $a=Executor::run('decline_detection',seriesInput('2026-01-01',[100,50,50,50]),7,$lang);$a['id']=1;
 foreach([['same_window','2026-01-01',[100,85,72,61],'clicks','COMPARABLE'],['shifted','2026-02-01',[100,85,72,61],'clicks','COMPARABLE'],['overlap','2026-01-02',[100,85,72,61],'clicks','COMPARABLE'],['longer','2026-02-01',[100,85,72,61,55],'clicks','INCOMPARABLE'],['other_metric','2026-01-01',[100,85,72,61],'impressions','INCOMPARABLE']] as [$name,$start,$values,$metric,$status]){
  $b=Executor::run('decline_detection',seriesInput($start,$values,$metric),7,$lang);$b['id']=2;$before=serialize([$a,$b]);$cmp=C::compare($a,$b);
  semanticComparison($cmp['status']===$status,$name.'/status');
  if($status==='COMPARABLE'){
   $alert=array_values(array_filter($cmp['groups'],static fn($g)=>$g['metric']==='alerts'))[0]['change'];
   semanticComparison($alert['before']===1&&$alert['after']===0&&$alert['change']==='CHANGED',$name.'/one-to-zero-not-fixed');
   semanticComparison($cmp['groups'][0]['baseline_period']['start']==='2026-01-01'&&$cmp['groups'][0]['current_period']['start']===$start,$name.'/actual-periods');
  }else{
   semanticComparison(count(array_filter($cmp['groups'],static fn($g)=>$g['change']!==null))===0,$name.'/no-false-change');
   semanticComparison($name==='longer'?array_unique(array_column($cmp['groups'],'reason'))===['PERIOD_SCOPE_MISMATCH']:in_array('content_context',$cmp['mismatched_fields'],true),$name.'/specific-reason');
  }
  $record=C::record($cmp,7,$lang);$limits=$record['result']['detail']['metric_comparison']['limitations'];
  $word=match($lang){'ru'=>'не устанавливает причину','ua'=>'не встановлює причину',default=>'does not establish a cause'};
  semanticComparison(count(array_filter($limits,static fn($l)=>str_contains($l,$word)))===1,$name.'/interpretation-limit');
  semanticComparison(serialize([$a,$b])===$before,$name.'/immutable');
  if($name==='shifted'){
   $html=html_entity_decode(strip_tags(View::render($record,$lang)),ENT_QUOTES,'UTF-8');$pdf=PdfUnicodeText::extract(Pdf::render($record,$lang));
   semanticComparison(str_contains($html,$word)&&str_contains(preg_replace('/\s+/u',' ',$pdf),$word),'localized HTML/PDF interpretation');
  }
 }
}
echo json_encode(['status'=>'PASS','checks'=>$n,'cases'=>5,'locales'=>3,'scope'=>'Literal alert1→0,period duration/overlap and metric mismatch;not causal/source/full acceptance','provider_calls'=>0]).PHP_EOL;
