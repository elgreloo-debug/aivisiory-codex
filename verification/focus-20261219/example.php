<?php
require 'src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol};
preg_match('/```json\s*(.*?)\s*```/s',file_get_contents('verification/focus-20261219/acceptance.md'),$m);
$d=json_decode($m[1],true,512,JSON_THROW_ON_ERROR);
foreach([0,1] as $i){
 if($i)$d['html']=str_replace(['<h1>Кофе для дома','<a href'],['<h1>Каталог','<a hidden href'],$d['html']);
 $r=Executor::run('page_seo',ServiceInputProtocol::normalize('page_seo',$d),7,'ru',['url'=>$d['url']]);
 $e=array_column($r['checks'],'evidence','code');
 if([$e['B05']['keyword_matches'],$e['B12']['capture_issues'],$e['H10']['contact_barriers']]!==[3-$i,$i,$i])throw new Exception('example mismatch');
 echo "PASS manual guide data, version $i\n";
}
