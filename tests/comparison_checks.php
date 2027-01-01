<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/support/PdfOrder.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf,View};
$url='https://example.org/page';
$run=fn($service,$data,$lang='en')=>Executor::run($service,$data,7,$lang,['url'=>$url]);
$pages=[['url'=>$url,'keywords'=>['B']],['url'=>'https://a.example/','keywords'=>['b','C','c','07']],['url'=>'https://b.example/','keywords'=>['C','7']]];
$observations=[];
foreach([90,100,20,50,0] as $i=>$ms)$observations[]=['url'=>$url,'at'=>"2026-01-01T00:00:0{$i}Z",'status'=>200,'response_ms'=>$ms,'sample_kind'=>$i===4?'field':'lab'];
$capture=['url'=>$url,'html'=>'<html><body>Tea</body></html>','page_capture'=>compact('url','observations')];
foreach(['en','ru','ua'] as $lang){
 foreach([true,false] as $before){
  $input=['pages'=>$pages,'start'=>'2026-01-01','end'=>'2026-01-10'];
  if(!$before)$input['pages'][0]['keywords']=['B','c','7','07'];
  foreach(['content_gaps'=>['B27','J07'],'competitor_analysis'=>['J08'],'page_seo'=>['C22']] as $service=>$ids){
   $data=$service==='page_seo'?$capture:$input;
   if(!$before&&$service==='page_seo')$data['page_capture']['observations'][0]['response_ms']=25;
   $result=$run($service,$data,$lang);
   $saved=['id'=>42,'created_at'=>'2026-12-19','result'=>$result];
   $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
   $expected=['#42'];
   foreach($ids as $id){
    $all=array_values(array_filter($result['checks'],fn($c)=>$c['code']===$id));
    pdfCheck(count($all)===1,$id);
    $c=$all[0];$e=$c['evidence'];
    if($id==='C22')pdfCheck($e['lab_p75_ms']===($before?90:50)&&$e['field_single_ms']===0&&$e['field_p75_ms']===null,'timings');
    else{
     pdfCheck($e['gap_phrases']===($before?3:0)&&$c['status']===($before?'NEEDS_REVIEW':'OBSERVED'),$id);
     if($id==='J07')pdfCheck($e['shared_gaps']===($before?1:0),'shared');
    }
    pdfCheck(str_contains($html,$c['recommendation']),"$id HTML");
    array_push($expected,$id,$c['recommendation']);
   }
   $file=tempnam(sys_get_temp_dir(),'cmp');
   try{
    file_put_contents($file,Pdf::render($saved,$lang));
    $count=inspectCatalog($file,$lang,$expected);
    echo "PASS $lang $service ".($before?'before':'after')." HTML PDF $count\n";
   }finally{unlink($file);}
  }
 }
}
foreach([['response_ms'=>-1],['response_ms'=>'4'],['sample_kind'=>'other'],['status'=>'timeout'],['url'=>'https://other.example/'],['at'=>'invalid'],['response_ms'=>null]] as $change){
 $bad=$capture;$bad['page_capture']['observations'][0]=$change+$observations[0];
 try{$run('page_seo',$bad);throw new RuntimeException('Invalid timing accepted');}
 catch(InvalidArgumentException $e){pdfCheck($e->getMessage()==='INVALID_HTML_INPUT','specific error');}
}
echo "PASS invalid observations\n";
$short=$capture;
$short['page_capture']['observations']=array_slice($observations,0,2);
$time=fn($data)=>array_column($run('page_seo',$data)['checks'],null,'code')['C22'];
pdfCheck($time($short)['evidence']['lab_p75_ms']===100,'two samples');
$short['page_capture']['observations']=[];
pdfCheck($time($short)['status']==='NOT_MEASURED','no duration');
foreach([['status'=>503],['response_ms'=>3600001]] as $change){
 $bad=$capture;$bad['page_capture']['observations'][0]=$change+$observations[0];
 try{$run('page_seo',$bad);throw new RuntimeException('Invalid timing accepted');}
 catch(InvalidArgumentException $e){pdfCheck($e->getMessage()==='INVALID_HTML_INPUT','specific error');}
}
$input['pages']=$pages;
$input['pages'][]=['url'=>'https://c.example/','keywords'=>['07','C']];
$row=array_column($run('competitor_analysis',$input)['checks'],null,'code')['J08'];
pdfCheck($row['evidence']['shared_gaps']===2&&$row['evidence']['universal_gaps']===1,'multi-page coverage');
$complete=$input;
foreach(['content_gaps','competitor_analysis'] as $service){
 foreach([0,1,2,3] as $empty){
  $partial=$complete;
  $partial['pages'][$empty]['keywords']=[];
  $result=$run($service,$partial);
  pdfCheck(array_key_exists('missing_terms',$result['metrics'])&&$result['metrics']['missing_terms']===null
   &&$result['detail']['metrics']['missing_terms']===null,'no inferred count');
  pdfCheck($result['recommendations']===[]&&$result['detail']['gaps']===[]&&$result['detail']['gap_evidence']===[],
   'no advice from partial evidence');
  $checks=array_column($result['checks'],null,'code');
  pdfCheck(!isset($checks['CONTENT_GAP']),'no gap signal');
  foreach($service==='content_gaps'?['B27','J07']:['J08'] as $code)
   pdfCheck($checks[$code]['status']==='NOT_MEASURED'&&$checks[$code]['evidence']['gap_phrases']===null,'empty keyword list');
 }
 $repeated=$run($service,$complete);
 pdfCheck($repeated['metrics']['missing_terms']===3&&count($repeated['recommendations'])===1,'complete lists restore analysis');
}
echo "PASS gaps, partial lists, two samples and unavailable timings\n";
