<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,Pdf,View};
use AIVisiory\Seo\PageElements;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfOrder.php';
require_once __DIR__.'/support/Pair33.php';
function pairRun(array $d,string $lang='en'):array{
 return Executor::run(isset($d['history'])?'decline_detection':'page_seo',$d,7,$lang,['url'=>'https://example.org/page']);
}
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach(pair33() as $name=>$d){
 $r=pairRun($d,$lang);$saved=['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$r];
 $doc=Pdf::render($saved,$lang);
 $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $fields=['#42'];
 if($name==='pilot'){
  pdfCheck(substr_count($doc,'/S /H3 ')===1,'P05 interval heading');
  $fields[]='-20%';$fields[]='2026-01-01';$fields[]='2026-01-02';
 }else{
  $checks=array_column($r['checks'],null,'code');
  foreach(['A17'=>3,'A25'=>5] as $id=>$n){
   $expected=match($name){'failed'=>$n,'stable'=>0,default=>null};
   $c=$checks[$id];
   pdfCheck($c['evidence']['capture_issues']===$expected&&$c['status']===match($name){'failed'=>'NEEDS_REVIEW','stable'=>'OBSERVED',default=>'NOT_MEASURED'},"$name $id");
   $fields[]=$id.' · '.PageElements::texts($lang)['name_'.$id];
   $fields[]=PageElements::texts($lang)[$id];
   $fields[]=PageElements::labels($lang)['request_samples'];
  }
 }
 foreach($fields as $word)pdfCheck(str_contains(pdfCompact($html),pdfCompact($word)),"$lang HTML $word");
 $file=tempnam(sys_get_temp_dir(),'pair');
 try{
  file_put_contents($file,$doc);
  if(isset($argv[1]))copy($file,"$argv[1]/$lang-$name.pdf");
  $pages+=inspectCatalog($file,$lang,$fields);
 }finally{unlink($file);}
 echo "PASS $lang $name HTML PDF\n";
}
echo "PASS $pages pages\n";
foreach([['at','2026-02-30T00:00:00Z'],['at','2026-01-01T00:00:00Z'],['url','https://other.org/'],['status',true],['status',600],['status','200']] as [$k,$v]){
 $d=pair33()['stable'];$d['page_capture']['observations'][1][$k]=$v;
 try{pairRun($d);throw new RuntimeException("accepted $k");}catch(InvalidArgumentException){}
}
foreach([[[],null,null],[[403,403],2,0],[[503,503],2,2],[[429,200],1,2],[['timeout'],1,null],[[200,200],0,0]] as [$codes,$a,$b]){
 $d=pair33()['stable'];$rows=&$d['page_capture']['observations'];$rows=array_slice($rows,0,count($codes));
 foreach($codes as $i=>$code)$rows[$i]['status']=$code;
 $checks=array_column(pairRun($d)['checks'],null,'code');
 foreach(['A17'=>$a,'A25'=>$b] as $id=>$wanted)pdfCheck($checks[$id]['evidence']['capture_issues']===$wanted,$id);
 unset($rows);
}
$d=pair33()['stable'];unset($d['page_capture']['robots']);
pdfCheck(array_column(pairRun($d)['checks'],null,'code')['A17']['status']==='NOT_MEASURED','missing robots');
echo "PASS HTTP boundaries and missing data\n";
