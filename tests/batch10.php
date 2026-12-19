<?php
declare(strict_types=1);
use AIVisiory\Seo\{PageElements,FactorPresentation};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Batch10.php';
require_once __DIR__.'/support/PdfOrder.php';
function batchRun(string $s,array $data,string $lang='ru'):array{
 return Executor::run($s,ServiceInputProtocol::normalize($s,$data),7,$lang,['url'=>'https://example.org/page']);
}
$cases=batchCases();
$pages=0;
foreach(['ru','en','ua'] as $lang)foreach($cases as $name=>$data){
 [$s,$phase]=explode('/',$name);
 $ok=$phase==='after';
 $result=batchRun($s,$data,$lang);
 $saved=['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$result];
 $html=pdfCompact(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 $checks=array_column($result['checks'],null,'code');
 $words=[];
 foreach(batchIds()[$s] as $id){
  $c=FactorPresentation::check($checks[$id],$lang);
  pdfCheck($c['status']===($ok?'OBSERVED':($id==='C22'?'NOT_MEASURED':'NEEDS_REVIEW')),"$name $id ".$c['status']);
  $e=$c['evidence'];
  if($id==='C22'){
   pdfCheck(($e['lab_p75_ms']??null)===($ok?300:null)&&($e['field_single_ms']??null)===($ok?12:null)&&!isset($e['field_p75_ms']),$id);
  }elseif($s==='schema'){
   pdfCheck($e['review_errors']===($ok?0:match($id){'H13'=>2,'G30'=>6,default=>1}),"$id ".json_encode($e));
  }else{
   pdfCheck($e['gap_phrases']===($ok?0:3)&&($id==='B27'?$e['matched_phrases']===($ok?4:1):$e['shared_gaps']===($ok?0:1)),$id);
  }
  $words[]=$c['recommendation'];
  $words[]=$c['limitation'];
  foreach(PageElements::labels($lang) as $key=>$label)if(isset($e[$key]))$words[]=$label;
 }
 foreach(array_unique($words) as $word)pdfCheck(str_contains($html,pdfCompact($word)),"HTML $name $word");
 $tmp=tempnam(sys_get_temp_dir(),'batch');
 try{
  file_put_contents($tmp,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($tmp,$lang,array_unique($words));
 }finally{unlink($tmp);}
 echo "PASS $lang $name ".implode(',',batchIds()[$s])."\n";
}
echo "PASS $pages PDF pages\n";
function batchProbe(string $service,array $data):array{
 return array_column(batchRun($service,$data)['checks'],null,'code');
}
function rejectedBatch(string $s,array $data):void{
 try{batchRun($s,$data);}catch(InvalidArgumentException){return;}
 throw new RuntimeException("Invalid input accepted for $s");
}
foreach(['{','{}','{"@type":"Unknown"}','{"@type":123}'] as $json){
 $r=batchProbe('schema',['html'=>'<html><head><script type="application/ld+json">'.$json.'</script></head><body>Tea</body></html>']);
 foreach(batchIds()['schema'] as $id)pdfCheck($r[$id]['status']!=='OBSERVED',"invalid $id");
}
foreach(['09:00:00'=>'OBSERVED','25:00'=>'NEEDS_REVIEW'] as $time=>$status){
 $node=['@type'=>'LocalBusiness','openingHoursSpecification'=>['dayOfWeek'=>['Monday','https://schema.org/Tuesday'],'opens'=>$time,'closes'=>'01:00']];
 $r=batchProbe('schema',['html'=>'<html><head><script type="application/ld+json">'.json_encode($node).'</script></head><body>Tea</body></html>']);
 pdfCheck($r['N05']['status']===$status,'N05 specification');
}
foreach(['response_ms'=>-1,'sample_kind'=>'unknown','status'=>'timeout','url'=>'https://other.example/'] as $key=>$bad){
 $d=$cases['page_seo/after'];
 $d['page_capture']['observations'][0][$key]=$bad;
 rejectedBatch('page_seo',$d);
}
$d=$cases['page_seo/after'];
unset($d['page_capture']);
$d['http_evidence']=['status'=>200,'observed_at'=>'2026-01-01T00:00:00Z','ttfb_ms'=>5,'response_ms'=>15];
$r=batchProbe('page_seo',$d)['C22']['evidence'];
pdfCheck($r['single_response_ms']==15&&!isset($r['lab_p75_ms']),'single');
foreach(['content_gaps','competitor_analysis'] as $s){
 $d=$cases[$s.'/before'];
 $d['pages'][0]['keywords']=[];
 $empty=batchRun($s,$d);
 pdfCheck(empty($empty['recommendations']),"Empty comparison $s");
 $r=array_column($empty['checks'],null,'code');
 foreach(batchIds()[$s] as $id)pdfCheck($r[$id]['status']==='NOT_MEASURED',$id);
 $d['pages'][]=$d['pages'][1];
 rejectedBatch($s,$d);
}
echo "PASS boundaries
";
