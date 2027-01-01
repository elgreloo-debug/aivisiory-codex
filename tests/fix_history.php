<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,ReportLocale,Pdf};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfOrder.php';
$context=['url'=>'https://example.org/page'];
$before='<html><head><title>Tea</title></head><body><button>Tea</button><img src="/tea.jpg"></body></html>';
$after=str_replace('<button>Tea</button>','<button></button><input type="search"><h1>Tea</h1>',$before);
$base=Executor::run('page_seo',['html'=>$before],7,'en',$context);
$context['report']=['id'=>1,'result'=>$base,'created_at'=>'2026-12-31 12:00:00'];
$result=Executor::run('fix_verification',['html'=>$after,'report_id'=>1],7,'en',$context);
$saved=['id'=>2,'url_id'=>3,'result'=>$result,'created_at'=>'2026-12-31 12:01:00'];
$original=serialize($saved);
foreach(['en'=>'Repeat HTML check','ru'=>'Повторная проверка HTML','uk'=>'Повторна перевірка HTML'] as $lang=>$title){
 $html=View::render($saved,$lang);
 $doc=new DOMDocument();
 @$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET);
 $xp=new DOMXPath($doc);
 $root=$xp->query('//*[@id="saved-verification"]')->item(0);
 pdfCheck($root&&str_contains($root->textContent,$title),"summary $lang");
 pdfCheck(!str_contains($html,'verification-source'),"no inferred original $lang");
 $linked=$saved;
 $linked['result']['detail']['baseline_report_id']=16;
 $linkedHtml=View::render($linked,$lang);
 pdfCheck(str_contains($linkedHtml,'service_report_id=16#service-content')&&str_contains($linkedHtml,' #16</a>'),"original report $lang");
 $summary=ReportLocale::patch($result,$lang)['verification'];
 pdfCheck($summary['title']===$title,"presentation $lang");
 $presentation=ReportLocale::patch($result,$lang);
 $producer=AIVisiory\ServiceWorkbench\Catalog::title('page_seo',$lang);
 pdfCheck(str_contains($summary['scope'],$producer),"scope $lang");
 pdfCheck(!str_contains(implode(' ',$presentation['comparison_lines']['changes']),'USER_SUPPLIED_HTML'),"translated metric source $lang");
 $types=['persistent_issues'=>5,'new_issues'=>1,'resolved_issues'=>1,'first_issues'=>1];
 pdfCheck(array_column($summary['groups'],'key')===array_keys($types),"order $lang");
 foreach($types as $key=>$count){
  $group=$xp->query(".//*[@data-delta='$key']",$root)->item(0);
  pdfCheck($group&&$xp->query('.//li',$group)->length===$count,"$key $lang");
  pdfCheck($xp->query('.//a',$group)->length===($key==='resolved_issues'?0:$count),"links $key $lang");
 }
 foreach($xp->query('.//a',$root) as $link){
  $id=substr($link->getAttribute('href'),1);
  $target=$doc->getElementById($id);
  pdfCheck($target&&$target->nodeName==='details'&&str_contains($target->firstChild->textContent,$link->textContent),"target $lang $id");
 }
 $tmp=tempnam(sys_get_temp_dir(),'fix-');
 try{
  file_put_contents($tmp,Pdf::render($saved,$lang));
  $text=pdfCompact(pdfRead('pdftotext -raw',$tmp));
  pdfCheck(!str_contains($text,'USER_SUPPLIED_HTML')&&str_contains($text,pdfCompact($producer)),"PDF metric context $lang");
  pdfCheck(str_contains($text,pdfCompact($title)),"PDF title $lang");
  foreach($summary['groups'] as $group){
   pdfCheck(str_contains($text,pdfCompact($group['label'].' · '.count($group['items']))),"PDF group $lang");
  }
 }finally{unlink($tmp);}
 pdfCheck(serialize($saved)===$original,"immutable $lang");
 echo "PASS $lang stored HTML, presentation, PDF, links and immutable data\n";
}
$legacy=$result;
unset($legacy['detail']['comparison']);
pdfCheck(!isset(ReportLocale::patch($legacy,'ru')['verification']),'no invented legacy comparison');
foreach([['status'=>'NOT_COMPARABLE'],['status'=>'COMPARABLE','new_issues'=>['<script>'],'resolved_issues'=>[],'persistent_issues'=>[]]] as $unsupported){
 $legacy['detail']['comparison']=$unsupported;
 $summary=ReportLocale::patch($legacy,'ua')['verification'];
 pdfCheck(!$summary['groups']&&str_contains($summary['notice'],'неможливо'),'no misleading counters for incompatible reports');
}
$clean=$result;
$clean['detail']['comparison']=['status'=>'COMPARABLE','new_issues'=>[],'resolved_issues'=>[],'persistent_issues'=>[],'newly_measured'=>['MISSING_TITLE']];
$groups=ReportLocale::patch($clean,'en')['verification']['groups'];
pdfCheck(count($groups)===3&&!array_filter(array_column($groups,'items')),'no new issues for first passing measurements');
echo "PASS missing and incompatible comparisons, first passing checks\n";
