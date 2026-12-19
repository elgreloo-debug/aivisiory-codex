<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\PageElements;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfOrder.php';
function ok7(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
require_once __DIR__.'/support/Six33.php';
require_once __DIR__.'/../src/ServiceWorkbench/FormSchemas.php';
function sixRun(array $d,string $lang='en'):array{
 return Executor::run('page_seo',$d,7,$lang,['url'=>'https://example.org/page']);
}
$cases=six33();$pages=0;
foreach(['en','ru','ua'] as $lang){
 $labels=AIVisiory\ServiceWorkbench\Text::formLabels($lang);
 $profiles=AIVisiory\ServiceWorkbench\FormSchemas::all();
 $locale=$lang==='ua'?'uk':$lang;
 foreach($profiles as $service=>$profile)foreach($profile['branches'] as $b)foreach($b['properties'] as $k=>$field)
  ok7(trim($field['title'][$locale]??$labels[$k]??'')!=='',"$lang $service $k missing label");
 echo "PASS $lang ".count($profiles)." form profiles\n";
 foreach($cases as $name=>$data){
  $result=sixRun($data,$lang);$rows=array_column($result['checks'],null,'code');
  $saved=['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$result];
  $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
  $expected=['#42'];
  foreach(['A02','A20','A29','A34','A15','A16'] as $id){
   $n=$name==='capture_before'?1:($name==='capture_partial'&&$id!=='A29'?null:0);
   $c=$rows[$id];
   ok7($c['status']===($n===null?'NOT_MEASURED':($n?'NEEDS_REVIEW':'OBSERVED')),"$name $id state ".$c['status']);
   ok7($c['evidence']['capture_issues']===$n,"$name $id count ".$c['evidence']['capture_issues']);
   $expected[]=$title=$id.' · '.PageElements::texts($lang)['name_'.$id];
   $expected[]=$tip=PageElements::texts($lang)[$id];
   ok7(str_contains($html,$title)&&str_contains($html,$tip),"$lang $id advice");
   if($n!==null){
    $expected[]=$label=PageElements::labels($lang)['capture_issues'];
    ok7(str_contains($html,$label.': '.$n),"$lang $id summary");
   }
  }
  $file=tempnam(sys_get_temp_dir(),'capture');
  try{
   file_put_contents($file,Pdf::render($saved,$lang));
   if(isset($argv[1]))copy($file,"$argv[1]/$lang-$name.pdf");
   $pages+=inspectCatalog($file,$lang,$expected);
  }finally{unlink($file);}
  echo "PASS $lang $name HTML PDF\n";
 }
}
echo "PASS $pages pages\n";
$good=$cases['capture_after'];
function sixFacts(array $d,string $id):array{
 return array_column(sixRun($d)['checks'],null,'code')[$id]['evidence'];
}
foreach([['mobile','url','https://example.org/other'],['desktop','width',360],['disabled','width',1024],['robots','url','https://other.org/robots.txt'],['desktop','html',str_repeat('x',262145)]] as [$k,$key,$v]){
 $d=$good;$d['page_capture'][$k][$key]=$v;
 try{sixRun($d);throw new RuntimeException("accepted invalid $k $key");}catch(InvalidArgumentException $e){}
}
$d=$good;$d['page_capture']['robots']['body']="User-agent: *\nDisallow: /page";
ok7(sixFacts($d,'A02')['robots_denial']===1,'robots denial');
$d['page_capture']['robots']['status']=503;
ok7(sixFacts($d,'A02')['capture_issues']===null,'robots unavailable');
$d=$good;$d['html']='<html><head><meta name="robots" content="none"><link rel="canonical" href="/other"></head><body><img src="http://example.org/img"><template><img src="http://example.org/skip"></template></body></html>';
ok7(sixFacts($d,'A02')['capture_issues']===2,'meta and canonical');
ok7(sixFacts($d,'A29')['mixed_resources']===1,'mixed active resource');
foreach(['Страница не найдена','Сторінку не знайдено','404 - Not Found'] as $title){
 $d=$good;$d['html']="<h1>$title</h1>";
 ok7(sixFacts($d,'A20')['capture_issues']===1,'soft 404 '.$title);
 $d['http_evidence']['status']=404;
 ok7(sixFacts($d,'A20')['capture_issues']===null,'real 404');
}
$d=$good;$d['page_capture']['desktop']['html']='<title>New</title><h1>Tea</h1><a href="/one"></a><a href="/one"></a>';
$d['page_capture']['mobile']['scroll_width']=388;
$d['page_capture']['mobile']['html']='<h1>Tea</h1>';
ok7(sixFacts($d,'A34')['changed_title']===1,'changed title');
ok7(sixFacts($d,'A15')['script_links']===1,'unique links');
ok7(sixFacts($d,'A16')['capture_issues']===4,'overflow, viewport, link and metadata');
$d['page_capture']['disabled']['html']=$d['page_capture']['desktop']['html'];
$d['page_capture']['desktop']['html']='<body></body>';
ok7(sixFacts($d,'A15')['script_links']===1&&sixFacts($d,'A15')['empty_render']===1,'removed link and blank');
echo "PASS boundaries, HTTP, robots and DOM differences\n";
