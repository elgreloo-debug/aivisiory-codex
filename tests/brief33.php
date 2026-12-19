<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\PageElements;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Seven33.php';
require_once __DIR__.'/support/PdfOrder.php';
function ok7(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
require_once __DIR__.'/support/Brief33.php';
$run=fn($data,$lang='en')=>Executor::run('internal_links',$data,7,$lang,['url'=>'https://example.org/page']);
$cases=brief33();
$keys=['E09'=>'review_anchors','E11'=>'missing_landings','E13'=>'first_difference','E15'=>'candidate_links','B19'=>'faq_answers','B22'=>'over_budget','B25'=>'missing_sections'];
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach($cases as $name=>$data){
 $result=$run($data,$lang);
 $rows=array_column($result['checks'],null,'code');
 [$states,$numbers]=match($name){
  'brief_before'=>['RRRRRRR',[1,1,1,1,0,1,1]],
  'brief_after'=>['OOOOOOO',[0,0,null,0,1,0,0]],
  'brief_unknown'=>['NNNNNNN',[null,null,null,null,0,null,null]],
  'brief_boundary'=>['RRROROR',[1,1,null,0,0,0,1]]
 };
 $saved=['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$result];
 $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $expected=['#42'];
 foreach(array_keys($keys) as $index=>$code){
  $check=$rows[$code];
  $facts=$check['evidence'];
  ok7($check['status']===['N'=>'NOT_MEASURED','O'=>'OBSERVED','R'=>'NEEDS_REVIEW'][$states[$index]],"$name $code state");
  ok7(($facts[$keys[$code]]??null)===$numbers[$index],"$name $code count");
  ok7($facts['html_sha256']===hash('sha256',$data['html']),"$name source");
  $expected[]=$code;
  $expected[]=$tip=PageElements::texts($lang)[$code];
  ok7(str_contains($html,$tip),"$name $lang $code HTML");
  if($numbers[$index]!==null){
   $expected[]=$label=PageElements::labels($lang)[$keys[$code]];
   ok7(str_contains($html,$label.': '.$numbers[$index]),"$name $code summary");
  }
 }
 $file=tempnam(sys_get_temp_dir(),'brief');
 try{
  file_put_contents($file,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($file,$lang,$expected);
  $empty=match($lang){'ru'=>'По измеренным данным рекомендации не сформированы.','ua'=>'За виміряними даними рекомендації не сформовані.',default=>'No recommendation was generated from the measured evidence.'};
  ok7(!str_contains(pdfCompact(pdfRead('pdftotext',$file)),pdfCompact($empty)),'contradictory advice');
 }finally{unlink($file);}
 echo "PASS $name $lang $states HTML PDF\n";
}
$base=$cases['brief_before'];
foreach([null,[],['sentence_limit'=>0],['sentence_limit'=>201],['sections'=>['A',' a ']],['category_path'=>'x'],['sections'=>array_fill(0,21,'A')],['unknown'=>1],['landings'=>[['url'=>'https://example.org/page','phrase'=>'Tea']]],['landings'=>[['url'=>'https://example.net/x','phrase'=>'Tea']]],['landings'=>array_fill(0,2,$base['page_review']['landings'][0])]] as $invalid){
 try{$run(['page_review'=>$invalid]+$base);throw new RuntimeException('Bad brief accepted');}catch(InvalidArgumentException){}
}
foreach([null,[],[true],['A','a'],array_fill(0,11,'x')] as $invalid){
 try{$run(['target_titles'=>[['approved_labels'=>$invalid]+$base['target_titles'][0]]]+$base);throw new RuntimeException('Bad label accepted');}catch(InvalidArgumentException){}
}
$more=['html'=>'<nav><ol></ol><ol></ol></nav><main><p>Tea</p><a hidden href="/tea">Tea</a><h2 hidden>Price</h2></main>','page_review'=>$base['page_review']];
$rows=array_column($run($more)['checks'],null,'code');
ok7($rows['E13']['status']==='NOT_MEASURED'&&$rows['E15']['evidence']['candidate_rows']==='1'&&$rows['B25']['evidence']['missing_sections']===2,'ambiguous path or hidden content');
echo "PASS 12 PDFs $pages pages, hidden nodes, ambiguous lists and 16 invalid inputs\n";
// One source page with duplicate edges to the shop, no direct edge to tea.
// Repeating headings/questions does not satisfy a different section or hide a missing answer.
$dup=$base;
$dup['html'].='<main><a href="/shop#two">Дом на море</a><h2>Delivery</h2><details><summary>Price?</summary>10 EUR</details><p>Tea for every day.</p></main>';
$checks=array_column($run($dup)['checks'],'evidence','code');
foreach(['E11'=>['missing_landings',1],'E15'=>['candidate_links',1],'B19'=>['faq_questions',2],'B22'=>['over_budget',2],'B25'=>['missing_sections',1],'E09'=>['review_anchors',2]] as $code=>[$field,$count])
 ok7($checks[$code][$field]===$count,"duplicate $code");
ok7($checks['B19']['faq_answers']===1,'one answer');
$broken=$base;
$broken['html'].='<a href="https://[">Malformed</a>';
$checks=array_column($run($broken)['checks'],null,'code');
ok7($checks['E11']['status']==='NOT_MEASURED'&&$checks['E15']['status']==='NOT_MEASURED','invalid edges');
$plain=$cases['brief_after'];
unset($plain['target_titles'][0]['approved_labels']);
$checks=array_column($run($plain)['checks'],null,'code');
ok7($checks['E09']['status']==='OBSERVED','single dictionary synonym');
$plain['target_titles'][0]['title']='Транспортное средство';
$checks=array_column($run($plain)['checks'],null,'code');
ok7($checks['E09']['status']==='NEEDS_REVIEW','synonym requires confirmation');
echo "PASS duplicate anchors, headings, questions and paragraphs, unresolved edge and unconfirmed synonym\n";
