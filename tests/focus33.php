<?php
declare(strict_types=1);
use AIVisiory\Seo\{PageElements,FactorPresentation};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Focus33.php';
require_once __DIR__.'/support/PdfOrder.php';
function focusRun(array $data,string $lang='en'):array{
 return Executor::run('page_seo',ServiceInputProtocol::normalize('page_seo',$data),7,$lang,['url'=>'https://example.org/page']);
}
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach(focus33() as $name=>$d){
 $n=(int)($name==='focus_after');$bad=1-$n;
 $r=focusRun($d,$lang);
 $saved=['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$r];
 $html=pdfCompact(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 $checks=array_column($r['checks'],null,'code');
 $words=[];
 foreach([
  'D06'=>['organizations'=>1,'named_organizations'=>$n],
  'D18'=>['invalid_declarations'=>$bad,'valid_declarations'=>$n,'actual_update_verified'=>false,'freshness_measured'=>false],
  'H10'=>['contact_link_candidates'=>1,'contact_barriers'=>$bad],
  'B05'=>['keyword_matches'=>3*$n,'capture_issues'=>$bad],
  'B12'=>['keyword_titles'=>$n,'keyword_h1'=>$n,'keyword_paragraphs'=>$n,'keyword_descriptions'=>0,'capture_issues'=>2*$bad],
  'C07'=>['focus_sync_js'=>$bad,'focus_head_css'=>2*$bad,'capture_issues'=>3*$bad],
  'C08'=>['focus_css'=>2*$bad,'focus_css_repeats'=>$bad,'focus_css_bad'=>0],
  'C09'=>['focus_js'=>2-$n,'focus_js_repeats'=>$bad,'focus_async'=>1,'capture_issues'=>2*$bad],
 ] as $id=>$facts){
  $c=FactorPresentation::check($checks[$id],$lang);
  pdfCheck($c['status']===($n?'OBSERVED':'NEEDS_REVIEW'),"$name $id ".$c['status']);
  pdfCheck($c['source']===(in_array($id[0],['B','C'])?'USER_IMPORTED_DATA':'HTML_ONLY'),$id);
  foreach($facts as $key=>$expected){
   pdfCheck(($c['evidence'][$key]??null)===$expected,"$id $key");
   if(!in_array($key,['actual_update_verified','freshness_measured'])&&$id!=='D18')$words[]=PageElements::labels($lang)[$key];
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
 echo "PASS focus $lang $name 8 factors HTML PDF\n";
}
echo "PASS $pages pages, tagged order, bounds, localized text and numbering\n";
$d=focus33()['focus_after'];
foreach([null,false,[],123,'','...',"a\nb",str_repeat('я',121)] as $bad){
 $d['page_capture']['primary_keyword']=$bad;
 try{focusRun($d);}catch(InvalidArgumentException){continue;}
 throw new RuntimeException('Invalid keyword accepted');
}
$d['page_capture']['primary_keyword']='tea';
$d['html']='<html><head><base href="https://example.org/a/"><meta name="description" content="TEA!"><link rel="stylesheet" href="x.css"><link rel="stylesheet" href="/a/x.css"><link rel="stylesheet" href="bad ref"><link rel="stylesheet" disabled href="z"><script src="bad ref"></script><script type="module" src="x.js"></script><script type="application/json" src="data"></script></head><body><h1>Team</h1><nav><p>tea</p></nav><p>Tea tea</p><p hidden>tea</p><a href="/contact" tabindex="-1">Call</a><a href="tel:123"><span hidden>Tel</span></a><a href="/contact" aria-labelledby="name"></a><span id="name">Help</span><a href="tel:321"><img alt="Phone" src="/i"></a><time itemprop="datePublished" datetime="2024-02-29"></time></body></html>';
$c=array_column(focusRun($d)['checks'],null,'code');
foreach(['C07'=>['focus_sync_js'=>0,'focus_head_css'=>2],'C08'=>['focus_css_repeats'=>1,'focus_css_bad'=>1],
 'C09'=>['focus_js'=>1,'focus_async'=>1,'focus_js_bad'=>1],
 'B05'=>['keyword_matches'=>2],'B12'=>['keyword_descriptions'=>1,'keyword_h1'=>0,'keyword_paragraphs'=>1],
 'H10'=>['contact_barriers'=>2,'contact_link_candidates'=>4]] as $id=>$facts)
 foreach($facts as $k=>$v)pdfCheck($c[$id]['evidence'][$k]===$v,"$id $k");
foreach(['D18','D06'] as $id)pdfCheck($c[$id]['status']==='NOT_MEASURED',$id);
unset($d['page_capture']['primary_keyword']);
$d['html']='<html><body><p>Nothing</p></body></html>';
$c=array_column(focusRun($d)['checks'],null,'code');
pdfCheck(!isset($c['B05'])&&!isset($c['B12'])&&$c['H10']['status']==='NOT_MEASURED','missing inputs');
echo "PASS missing input, invalid phrases, visible text, contact barriers, CSS and script edge cases\n";
