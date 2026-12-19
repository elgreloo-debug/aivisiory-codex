<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Executor;
function probe(string $service,array $d,string $id):array {
 $r=Executor::run($service,$d,7,'ru',['url'=>'https://example.org/page']);
 $c=array_column($r['checks'],null,'code')[$id];
 return [$c['status'],$c['evidence']];
}
foreach([['Автомобиль','Машина'],['Доставка','Доставка запрещена'],['Машина','Машина']] as [$text,$title]){
 [$s,$e]=probe('internal_links',['html'=>'<main><a href="/target">'.$text.'</a></main>','target_titles'=>[['url'=>'https://example.org/target','title'=>$title]]],'E09');
 echo "E09 $text → $title = $s\n";
}
$d=json_decode(file_get_contents(__DIR__.'/flow_after.json'),true,32,JSON_THROW_ON_ERROR);
foreach(['M17','M19'] as $id){
 [$s,$e]=probe('schema',$d,$id);
 echo "$id $s single document, no independent source\n";
}
foreach(['M12','M13','M14','M20','M21'] as $id){
 $html=$d;unset($html['schema_review']['journeys']);
 [$s,$e]=probe('schema',$html,$id);
 if($e['journey_records']!==0)throw new RuntimeException('Unexpected log');
 [$after,$e]=probe('schema',$d,$id);
 $broken=json_decode(file_get_contents(__DIR__.'/flow_before.json'),true,32,JSON_THROW_ON_ERROR);
 [$before,$issues]=probe('schema',$broken,$id);
 if($after!=='OBSERVED'||$before!=='NEEDS_REVIEW'||$e['review_errors']!==0||$issues['review_errors']!==1)throw new RuntimeException($id);
 echo "$id no log = 0 steps, $before → $after, ".$e['journey_records']." imported steps\n";
}
