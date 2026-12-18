<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/View.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{View,Pdf};
$n=0;function cdl(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);$n++;}
foreach(['en','ru','uk','ua'] as $lang){$title=match($lang){'ru'=>'Сравнение с базовым отчётом','uk','ua'=>'Порівняння з базовим звітом',default=>'Baseline comparison'};$states=match($lang){'ru'=>['Сопоставимы','Частично сопоставимы','Несопоставимы'],'uk','ua'=>['Порівнювані','Частково порівнювані','Непорівнювані'],default=>['Comparable','Partially comparable','Not comparable']};
 foreach(['COMPARABLE','PARTIAL_COMPARISON','INCOMPARABLE'] as $i=>$state){$comparison=['status'=>$state,'reason'=>null,'changes'=>[['metric'=>'alerts','before'=>1,'after'=>1,'unit'=>'count','source'=>'USER_SUPPLIED_DATA','change'=>'UNCHANGED']],'not_measured'=>[['metric'=>'clicks','reason'=>'NOT_MEASURED']],'limitations'=>['Comparison requires the same service, URL, scope, source and analyzer version.','A missing metric is NOT_MEASURED, never evidence that an issue was fixed.']];$saved=['id'=>1,'created_at'=>'2026-11-15 00:00:00','result'=>['service'=>'decline_detection','status'=>'PARTIAL','source'=>'USER_SUPPLIED_DATA','observed_at'=>null,'url'=>null,'metric_provenance'=>[],'detail'=>['metric_comparison'=>$comparison],'checks'=>[],'recommendations'=>[],'limits'=>[]]];$original=serialize($saved);$html=View::render($saved,$lang);preg_match('~<section class="service-evidence"><h4>'.preg_quote($title,'~').'</h4>(.*?)</section>~s',$html,$section);cdl(isset($section[1]),'comparison section');$visible=$section[1];$text=PdfUnicodeText::extract(Pdf::render($saved,$lang));
 $reason=\AIVisiory\ServiceWorkbench\ReportComparison::reasonText("NOT_MEASURED",$lang);
 foreach([$visible,$text] as $output){
  cdl(str_contains(preg_replace("/\\s+/u","",$output),preg_replace("/\\s+/u","",$reason)),"missing reason preserved");
  cdl(!str_contains($output,"USER_SUPPLIED_DATA"),"localized comparison source");
 }
 cdl(str_contains($visible,$states[$i])&&str_contains($text,$states[$i]),'localized status HTML/PDF');cdl(!str_contains($visible,$state)&&!str_contains($text,$state),'machine status hidden in presentation');cdl(!str_contains($visible,'UNCHANGED')&&!str_contains($text,'UNCHANGED'),'machine change hidden');cdl(!str_contains($visible,'NOT_MEASURED')&&!str_contains($text,'NOT_MEASURED'),'missing measurement explained');cdl(serialize($saved)===$original,'saved codes immutable');
 }
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'HTML comparison section and actual PDF localized states/change/limitations,immutable stored codes EN/RU/UK/UA']).PHP_EOL;
