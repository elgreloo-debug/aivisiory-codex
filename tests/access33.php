<?php
declare(strict_types=1);
use AIVisiory\Seo\{PageElements,FactorPresentation};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Access33.php';
require_once __DIR__.'/support/PdfOrder.php';
function accessRun(array $data,string $lang='en',string $service='page_seo'):array{
 return Executor::run($service,ServiceInputProtocol::normalize($service,$data),7,$lang,['url'=>'https://example.org/page']);
}
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach(access33() as $name=>$d){
 $text=str_contains($name,'_text_');$n=(int)str_ends_with($name,'_after');$bad=1-$n;
 $r=accessRun($d,$lang,$text?'content':'page_seo');
 $saved=['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$r];
 $html=pdfCompact(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 $checks=array_column($r['checks'],null,'code');
 $words=[];
 $a11y=['images_missing_alt_attribute'=>$bad,'unlabelled_form_controls'=>$bad,'unnamed_links_or_buttons'=>$bad,'automated_issue_count'=>3*$bad];
 $expected=$text?[
  'B10'=>['visible_word_count_estimate'=>$n?11:8],
  'I02'=>['sentences_with_4plus_words'=>1+$n,'longest_sentence_words'=>6-$n],
  'I03'=>['heading_level_jumps'=>$bad,'h1_count'=>1,'empty_headings'=>0],
  'I04'=>['nav_targets'=>1,'nav_faults'=>$bad],
 ]:[
  'G16'=>['invalid_citations'=>2*$bad,'citation_markup_count'=>1,'explicit_reference_links'=>1],
  'G18'=>['timeline_issues'=>$bad,'publication_date_declarations'=>1,'modification_date_declarations'=>1],
  'G27'=>$a11y,'H16'=>$a11y,'I05'=>$a11y,
 ];
 foreach($expected as $id=>$facts){
  $c=FactorPresentation::check($checks[$id],$lang);
  pdfCheck($c['status']===($n||in_array($id,['B10','I02'],true)?'OBSERVED':'NEEDS_REVIEW'),"$name $id ".$c['status']);
  pdfCheck($c['source']==='HTML_ONLY',$id);
  foreach($facts as $key=>$expected){
   pdfCheck(($c['evidence'][$key]??null)===$expected,"$id $key");
   $words[]=PageElements::labels($lang)[$key];
  }
  foreach(['recommendation','limitation'] as $key){
   $words[]=$c[$key];
   pdfCheck($c[$key]!==''&&($lang==='en'||preg_match('/\p{Cyrillic}/u',$c[$key])),"$lang $id $key");
  }
 }
 foreach($words as $word)pdfCheck(str_contains($html,pdfCompact($word)),"HTML $word");
 $tmp=tempnam(sys_get_temp_dir(),'focus');
 try{
  file_put_contents($tmp,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($tmp,$lang,$words);
 }finally{unlink($tmp);}
 echo "PASS $lang $name HTML PDF\n";
}
echo "PASS $pages pages, tagged order, bounds, localized text and numbering\n";
function accessProbe(string $html,string $service='page_seo'):array{
 $r=accessRun(['html'=>'<html>'.$html.'</html>','url'=>'https://example.org/page'],'en',$service);
 return array_column($r['checks'],null,'code');
}
$none=accessProbe('<body><time datetime="12:00">Noon</time><a rel="external" href="/ad">Ad</a><button hidden></button><div inert><button></button></div></body>');
foreach(['G16','G18'] as $id)pdfCheck($none[$id]['status']==='NOT_MEASURED',"incidental $id");
foreach(['G27','H16','I05'] as $id)pdfCheck($none[$id]['evidence']['automated_issue_count']===0,"inactive $id");
foreach([['2026-02-29','2026-03-02','NEEDS_REVIEW'],['2024-02-29','2024-02-29','OBSERVED'],
 ['2026-01-01T02:00:00+02:00','2026-01-01T00:00:00Z','OBSERVED'],
 ['2026-01-01','2026-01-01T00:00:00Z','NEEDS_REVIEW']] as [$from,$to,$status]){
 $r=accessProbe('<head><meta itemprop="datePublished" content="'.$from.'"><meta itemprop="dateModified" content="'.$to.'"></head><body>Tea</body>');
 pdfCheck($r['G18']['status']===$status,"dates $from $to");
}
$overflow=accessProbe('<head>'.str_repeat('<meta itemprop="datePublished" content="2026-01-01">',21).'</head>');
pdfCheck($overflow['G18']['status']==='NOT_MEASURED','bounded timeline');
$refs=accessProbe('<body><blockquote cite="/study">Text</blockquote><q cite="javascript:void(0)">X</q><cite>Title</cite></body>');
pdfCheck($refs['G16']['evidence']['invalid_citations']===1,'invalid source');
$short=accessProbe('<body><main><p>Only three words.</p><script>Ignore these six words in scripts.</script></main></body>','content');
foreach(['I02','I03','I04'] as $id)pdfCheck($short[$id]['status']==='NOT_MEASURED',"missing $id");
pdfCheck($short['B10']['evidence']['visible_word_count_estimate']===3,'script excluded');
echo "PASS missing and malformed data, unrelated links and dates, time zones, scripts and hidden actions\n";
