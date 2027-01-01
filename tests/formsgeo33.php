<?php
declare(strict_types=1);
use AIVisiory\Seo\{PageElements,FactorPresentation};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/FormsGeo33.php';
require_once __DIR__.'/support/PdfOrder.php';
function formsRun(array $data,string $lang='en'):array{
 return Executor::run('page_seo',ServiceInputProtocol::normalize('page_seo',$data),7,$lang,['url'=>'https://example.org/page']);
}
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach(formsGeo33() as $name=>$d){
 $n=(int)($name==='formsgeo_after');$bad=1-$n;
 $r=formsRun($d,$lang);
 $saved=['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$r];
 $html=pdfCompact(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 $checks=array_column($r['checks'],null,'code');
 $words=[];
 foreach([
  'H02'=>['cta_label_candidates'=>$n,'inactive_ctas'=>$bad],
  'H05'=>['required_control_count'=>1,'required_unlabelled'=>$bad],
  'H18'=>['lead_forms'=>1,'lead_issues'=>$bad],
  'I06'=>['form_control_count'=>3,'unlabelled_form_controls'=>2*$bad],
  'I07'=>['search_control_candidates'=>1,'filter_control_candidates'=>1,'discovery_unlabelled'=>$bad],
  'G09'=>['declared_typed_entities'=>1,'declared_unnamed_entities'=>$bad],
  'G14'=>['duplicate_heading_texts'=>$bad,'empty_headings'=>0],
  'G15'=>['checked_title_declarations'=>1,'matching_title_declarations'=>$n],
 ] as $id=>$facts){
  $c=FactorPresentation::check($checks[$id],$lang);
  pdfCheck($c['status']===($n?'OBSERVED':'NEEDS_REVIEW'),"$name $id ".$c['status']);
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
 echo "PASS formsgeo $lang $name 8 factors HTML PDF\n";
}
echo "PASS $pages pages, tagged order, bounds, localized text and numbering\n";
function probeForms(string $body):array{
 return array_column(formsRun(['url'=>'https://example.org/page','html'=>'<html><head><title>Tea</title></head><body>'.$body.'</body></html>'])['checks'],null,'code');
}
$none=probeForms('<form><input type="hidden" name="search"><div hidden><input type="search" required></div><input disabled type="email"><fieldset disabled><select name="price"></select></fieldset></form>');
foreach(['H02','H05','H18','I06','I07','G09','G14','G15'] as $id)pdfCheck($none[$id]['status']==='NOT_MEASURED',"missing $id");
foreach(['<form><input type="email"><input type="password"></form>','<form role="search"><input type="email"></form>','<form><input type="search"></form>'] as $body)pdfCheck(probeForms($body)['H18']['status']==='NOT_MEASURED','unrelated form');
$x=probeForms('<form id="a"></form><label for="b">Phone</label><input form="a" id="b" type="tel" name="phone" required><input type="search"><button disabled>Buy</button><a href="#">Start</a>');
pdfCheck($x['H18']['status']==='OBSERVED'&&$x['I06']['status']==='OBSERVED'&&$x['I07']['status']==='NEEDS_REVIEW'&&$x['H02']['evidence']['inactive_ctas']===2,'association and disabled controls');
echo "PASS exclusions, missing inputs and external form owner\n";
$controls=[
 ['<img alt="City" id="city"><input aria-labelledby="missing city">',0],
 ['<template><span id="city">City</span></template><input aria-labelledby="city">',1],
 ['<select id="self" aria-labelledby="self"><option>Price</option></select>',1],
 ['<label><select name="sort"><option>Price</option></select></label>',1],
 ['<label><textarea>Draft</textarea></label>',1],
 ['<label for="other">Phone<input id="phone"></label>',1],
 ['<label>&nbsp;<input></label>',1],
 ['<label>First<input><input></label>',1],
 ['<label for="dup">First</label><input id="dup"><input id="dup">',1],
 ['<label><img alt="Search"><input type="search"></label>',0],
 ['<label for="field"><span>Country</span></label><select id="field"><option>Kyiv</option></select>',0],
 ['<label><span>Comment</span><textarea>Draft</textarea></label>',0],
];
foreach($controls as [$markup,$count]){
 $facts=probeForms('<form>'.$markup.'</form>');
 pdfCheck($facts['I06']['evidence']['unlabelled_form_controls']===$count,'label target '.$markup);
}
$standalone=probeForms('<input type="search" placeholder="Поиск">');
pdfCheck($standalone['I07']['status']==='NEEDS_REVIEW'&&$standalone['I06']['status']==='NOT_MEASURED','standalone search is not a submission form');
echo "PASS explicit, implicit, duplicate and standalone control labels\n";
$landmarks=probeForms('<div role="navigation"><a href="/">Home</a></div><nav hidden></nav><nav inert></nav><nav aria-hidden="true"></nav>');
pdfCheck($landmarks['E04']['evidence']['navigation_elements']===1,'active navigation landmark count');

// Required fields on public registration pages can be managed by JavaScript.
$outside='<input type="search" required><input disabled required><template><input required></template>'
 .'<div role="search"><input required></div><input form="absent" required><input type="hidden" required>'
 .'<input placeholder="Name" required><input type="password" aria-required="TRUE" aria-label="Password">'
 .'<input type="email"><label>Consent<input required type="checkbox"></label>';
foreach(['en'=>'outside HTML forms','ru'=>'вне HTML-форм','uk'=>'поза HTML-формами'] as $locale=>$label){
 $r=formsRun(['url'=>'https://example.org/page','html'=>'<html><body>'.$outside.'</body></html>'],$locale);
 $facts=array_column($r['checks'],null,'code');
 foreach(['H05'=>'required_unlabelled','I06'=>'unlabelled_form_controls'] as $id=>$counter){
  $c=FactorPresentation::check($facts[$id],$locale);
  pdfCheck($c['status']==='NEEDS_REVIEW'&&$c['evidence']['form_count']===0&&$c['evidence'][$counter]===1
    &&$c['evidence']['required_outside_forms']===3&&str_contains($c['limitation'],$label),"unowned required $locale $id");
 }
 pdfCheck($facts['H18']['status']==='NOT_MEASURED','no inferred leads');
}
$fixed=probeForms(str_replace('placeholder="Name"','aria-label="Name"',$outside));
pdfCheck($fixed['I06']['status']==='OBSERVED'&&$fixed['H05']['status']==='OBSERVED','rechecked labels');
$mixed=probeForms('<form id="a"><input required></form><input form="a" required><input required>');
pdfCheck($mixed['I06']['evidence']['form_control_count']===3&&$mixed['H05']['evidence']['required_outside_forms']===1,'no double count');
echo "PASS public required controls, mixed ownership, corrections and scope in three locales\n";
