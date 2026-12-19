<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../tests/support/Eight33.php';
use AIVisiory\ServiceWorkbench\Executor;
function runEight(array $d):array {
 $r=Executor::run(isset($d['topic_map'])?'internal_links':'schema',$d,7,'en',['url'=>'https://example.org/page']);
 return array_column($r['checks'],null,'code');
}
function expectEight(bool $test,string $s):void{
 if(!$test)throw new RuntimeException($s);
 echo "PASS $s\n";
}
foreach(glob(__DIR__.'/*.json') as $file){
 if(!str_starts_with(basename($file),'topic_')&&!str_starts_with(basename($file),'reference_'))continue;
 $d=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
 $r=runEight($d);
 foreach(isset($d['topic_map'])?['E02','E05','E09']:['M17','M19'] as $id)
  expectEight($r[$id]['status']===(str_contains($file,'unknown')?'NOT_MEASURED':(str_contains($file,'before')?'NEEDS_REVIEW':'OBSERVED')),basename($file)." $id");
}
$c=eight33(7);
$base=$c['reference_after'];
$r=runEight($base);
foreach(['M11','M17','M18','M19','M22'] as $id){
 $json=json_encode($r[$id]['evidence'],JSON_THROW_ON_ERROR);
 expectEight(!str_contains($json,'@example.org')&&!str_contains($json,'test-only')&&!str_contains($json,'order1')&&!str_contains($json,'manufacturer.example'),"$id aggregate-only evidence");
}
$d=$base;$d['schema_review']['compatibility']['pairs'][0]['model']='T3';
$r=runEight($d);expectEight($r['M19']['status']==='NOT_MEASURED'&&$r['M19']['evidence']['unknown_pairs']===1,'M19 unknown pair');
$d=$base;$d['schema_review']['seller_pages'][0]['name']='  abc ';
expectEight(runEight($d)['M17']['status']==='OBSERVED','M17 case and spacing');
$d=$base;$d['html'].='<script type="application/ld+json">{"@type":"Organization","name":"Other"}</script>';
expectEight(runEight($d)['M17']['status']==='NOT_MEASURED','M17 ambiguous seller');
$d=$c['topic_before'];$d['topic_map'][1]['links'][]='https://example.org/b';
$r=runEight($d);expectEight($r['E02']['status']==='OBSERVED'&&$r['E05']['status']==='NEEDS_REVIEW','E02 path without E05 direct edge');
$d['topic_map'][0]['hub']=false;
$r=runEight($d);expectEight($r['E02']['status']==='NOT_MEASURED'&&$r['E05']['status']==='NEEDS_REVIEW','E02 missing root');
$d=$c['topic_after'];$d['topic_map'][]=['url'=>'https://example.org/c','topic'=>'other','hub'=>true,'links'=>['https://example.org/d','https://example.org/c']];
$d['topic_map'][]=['url'=>'https://example.org/d','topic'=>'other','hub'=>false,'links'=>['https://example.org/c']];
$r=runEight($d);expectEight($r['E02']['status']==='OBSERVED'&&$r['E05']['status']==='OBSERVED'&&$r['E02']['evidence']['topic_count']===2,'E02 E05 two topics with cycles');
foreach([['Машина','Автомобиль',0],['Доставка запрещена','Доставка',1],['Shipping','Delivery',0],['Доставка','Доставка запрещена',1],['Купити','Не купити',1],['Автомобиль','Автомобильная шина',1]] as [$anchor,$title,$want]){
 $d=$c['topic_after'];$d['target_titles'][0]['title']=$title;
 $d['html']='<a href="/a">'.$anchor.'</a>';
 $r=runEight($d);expectEight($r['E09']['evidence']['review_anchors']===$want,"E09 $anchor / $title");
}
