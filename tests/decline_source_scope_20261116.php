<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison,View,Pdf};
$n=0;
function scopeCheck(bool $value,string $label):void{global $n;if(!$value)throw new RuntimeException($label);$n++;}
$data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],'_source_context'=>['provider'=>'USER_DECLARED','property'=>'example.com','timezone'=>'UTC','filters'=>['country'=>'UA','device'=>'mobile'],'dimensions'=>['date','page'],'complete'=>true,'sampled'=>false]];
$profiles=[];
foreach(['en','ru','ua'] as $lang){
 $base=Executor::run('decline_detection',$data,7,$lang);$frozen=serialize($base);
 scopeCheck(ReportComparison::compare($base,$base)['status']==='COMPARABLE','same scoped data');
 foreach(['property'=>'other.example','provider'=>'other-declared-source','filters'=>['country'=>'US','device'=>'mobile'],'dimensions'=>['date','page','query']] as $key=>$value){
  $other=$data;$other['_source_context'][$key]=$value;$report=Executor::run('decline_detection',$other,7,$lang);$cmp=ReportComparison::compare($base,$report);
  scopeCheck($cmp['status']==='INCOMPARABLE'&&$cmp['changes']===[],'changed '.$key);
  scopeCheck(array_unique(array_column($cmp['not_measured'],'reason'))===['SAMPLE_SCOPE_MISMATCH'],'reason '.$key);
 }
 $reordered=$data;$reordered['_source_context']=array_reverse($reordered['_source_context'],true);$reordered['_source_context']['filters']=array_reverse($reordered['_source_context']['filters'],true);$reordered['_source_context']['dimensions']=['page','date'];
 scopeCheck(ReportComparison::compare($base,Executor::run('decline_detection',$reordered,7,$lang))['status']==='COMPARABLE','normalized object/dimension order');
 $sampled=$data;$sampled['_source_context']['sampled']=true;$report=Executor::run('decline_detection',$sampled,7,$lang);
 scopeCheck(count($report['detail']['alerts'])===1&&$report['recommendations']===[],'sampled observation not advice');
 $observationHeading=match($lang){'ru'=>'Наблюдения по датам','ua'=>'Спостереження за датами',default=>'Observations by date'};
 $combinedHeading=match($lang){'ru'=>'Наблюдения и рекомендации по датам','ua'=>'Спостереження та рекомендації за датами',default=>'Observations and recommendations by date'};
 foreach([$sampled, ['history'=>$data['history'],'_source_context'=>['complete'=>false]]] as $limited){
  $suppressed=Executor::run('decline_detection',$limited,7,$lang);
  scopeCheck($suppressed['detail']['data_quality']['recommendations_suppressed']&&$suppressed['recommendations']===[],'quality suppresses recommendations');
  $savedLimited=['id'=>1,'created_at'=>'2026-11-16 00:00:00','result'=>$suppressed];
  $htmlLimited=html_entity_decode(strip_tags(View::render($savedLimited,$lang)),ENT_QUOTES,'UTF-8');
  $pdfLimited=preg_replace('/\s+/u',' ',PdfUnicodeText::extract(Pdf::render($savedLimited,$lang)));
  scopeCheck(str_contains($pdfLimited,$observationHeading)&&!str_contains($pdfLimited,$combinedHeading),'PDF heading describes observations only');
  foreach([$htmlLimited,$pdfLimited] as $output){
   scopeCheck(str_contains($output,$suppressed['detail']['alerts'][0]['date']),'observation survives suppression');
   scopeCheck(str_contains($output,$suppressed['limits'][array_key_last($suppressed['limits'])]),'quality explanation shown');
  }
 }
 $cmp=ReportComparison::compare($base,$report);scopeCheck($cmp['status']==='INCOMPARABLE'&&$cmp['changes']===[],'sampled no comparison');
 scopeCheck(array_unique(array_column($cmp['not_measured'],'reason'))===['SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED'],'sampled reason');
 foreach(['property','timezone','filters'] as $key){$bad=$base;foreach($bad['metric_provenance'] as &$p)unset($p['sample_scope']['source_context'][$key]);unset($p);$cmp=ReportComparison::compare($bad,$bad);scopeCheck($cmp['status']==='INCOMPARABLE'&&$cmp['changes']===[],'matching malformed '.$key);}
 $absent=$data;unset($absent['_source_context']);$report=Executor::run('decline_detection',$absent,7,$lang);$cmp=ReportComparison::compare($base,$report);
 scopeCheck($cmp['status']==='INCOMPARABLE'&&$cmp['changes']===[],'one context absent');
 scopeCheck($report['detail']['data_quality']['independently_verified']===false,'absence not authentication');
 scopeCheck(serialize($base)===$frozen,'immutable baseline');
 $gradual=$data;foreach([100,85,72,61] as $i=>$value)$gradual['history'][$i]=['date'=>'2026-01-0'.($i+1),'value'=>$value];
 $report=Executor::run('decline_detection',$gradual,7,$lang);scopeCheck($report['recommendations']===[]&&$report['detail']['alerts']===[],'gradual decline no adjacent alert');
 $saved=['id'=>1,'created_at'=>'2026-11-16 00:00:00','result'=>$report];$before=serialize($saved);
 $html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);
 $disclaimer=match($lang){'ru'=>'подлинность не проверена','ua'=>'справжність не перевірено',default=>'authenticity is unverified'};
 scopeCheck(str_contains(html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8'),$disclaimer),'no-alert HTML retains unverified source');
 scopeCheck(str_contains($text,$disclaimer),'no-alert PDF retains unverified source');
 $empty=match($lang){'ru'=>'По измеренным данным рекомендации не сформированы.','ua'=>'За виміряними даними рекомендації не сформовані.',default=>'No recommendation was generated from the measured evidence.'};
 scopeCheck(str_contains(preg_replace('/\s+/u',' ',$text),$empty),'no-alert PDF states no generated recommendation');
 scopeCheck(serialize($saved)===$before,'presentation preserves no-alert result');
 $profiles[]=['locale'=>$lang,'base_identity'=>'USER_DECLARED','verified_source'=>false];
}
echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'Supplied source/filter metadata;not provider authentication or full factor acceptance','database_writes'=>0,'provider_calls'=>0]).PHP_EOL;
