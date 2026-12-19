<?php
declare(strict_types=1);
require_once __DIR__.'/Six33.php';
function pair33():array{
 $cases=[];
 foreach(['failed'=>[200,503,'timeout',200],'stable'=>[200,200],'unknown'=>[302]] as $name=>$series){
  $d=six33()['capture_after'];
  $d['page_capture']=array_intersect_key($d['page_capture'],array_flip(['url','robots']));
  if($name==='failed')$d['page_capture']['robots']['body']="User-agent: Googlebot\nDisallow: /page";
  foreach($series as $i=>$status)$d['page_capture']['observations'][]=['url'=>$d['url'],'at'=>"2026-01-01T00:0{$i}:00Z",'status'=>$status];
  $cases[$name]=$d;
 }
 $cases['pilot']=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]],
 'content_context'=>['page_url'=>'https://example.org/page','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
 return $cases;
}
