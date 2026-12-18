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
$cases=seven33();
$run=fn($id,$input,$lang)=>Executor::run($id,$input,7,$lang,['url'=>'https://example.org/page']);
$pages=0;
foreach(['ru','en','ua'] as $lang)foreach($cases as $name=>$input){
 $service=str_starts_with($name,'images')?'images':'internal_links';
 $r=$run($service,$input,$lang);
 $checks=array_column($r['checks'],null,'code');
 [$states,$counts]=match($name){
  'images_problem'=>['RR',[3,1,1,2,1]],'images_fixed'=>['OO',[2,0,1,2,0]],
  'images_absent'=>['NN',[0,0,0,0,0]],'images_inline'=>['ON',[1,0,0,0,0]],
  'links_problem'=>['ROROR',[3,1,1,1,0,1,1,0,2,2,2]],
  'links_fixed'=>['OOOOO',[1,0,0,0,0,0,1,1,1,1,1]],
  'links_absent'=>['NONNN',[0,0,0,0,0,0,0,null,0]],
  'links_base'=>['OONON',[1,0,0,2,0,0,0,null,1]]
 };
 $ids=$service==='images'?['B14','B15']:['B16','B17','E09','E14','E16'];
 ok7($r["metrics"]["elements_to_review"]===substr_count($states,"R"),"$name review count");
 $facts=[];
 foreach($ids as $i=>$id){
  $c=$checks[$id];
  ok7($c['status']===['N'=>'NOT_MEASURED','O'=>'OBSERVED','R'=>'NEEDS_REVIEW'][$states[$i]],"$name $id state");
  ok7($c['evidence']['html_sha256']===hash('sha256',$input['html']),"$name source");
  $facts+=array_intersect_key($c['evidence'],PageElements::labels($lang));
 }
 unset($facts['unresolved_hrefs']);
 ok7(array_values($facts)===$counts,"$name ".json_encode($facts));
 $saved=['id'=>45,'created_at'=>'2026-11-07 12:00:00','result'=>$r];
 $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $path=tempnam(sys_get_temp_dir(),'seven');
 try{
  file_put_contents($path,Pdf::render($saved,$lang));
  $expected=$ids;
  $expected[]=match($lang){"ru"=>"Факторы для ручной проверки","ua"=>"Фактори для ручної перевірки",default=>"Factors for manual review"};
  foreach($ids as $id){
   $tip=PageElements::texts($lang)[$id];
   ok7(str_contains($html,$tip),"$name $id HTML");
   $expected[]=$tip;
  }
  $pages+=inspectCatalog($path,$lang,$expected);
 }finally{unlink($path);}
 echo "PASS $lang $name $states HTML PDF\n";
}
$bad=$cases['links_fixed'];
foreach([['internal_link_limit'=>0],['internal_link_limit'=>10001],['target_titles'=>[['url'=>'https://other.example/x','title'=>'X']]],['target_titles'=>[['url'=>'https://example.org/missing','title'=>'X']]],['target_titles'=>array_merge($bad['target_titles'],$bad['target_titles'])]] as $change){
 try{$run('internal_links',$change+$bad,'en');throw new RuntimeException('invalid input accepted');}
 catch(InvalidArgumentException $e){ok7(in_array($e->getMessage(),['INVALID_INTEGER','INVALID_HTML_INPUT'],true),$e->getMessage());}
}
echo "PASS 24 PDFs $pages pages, invalid limits and unmatched titles\n";
