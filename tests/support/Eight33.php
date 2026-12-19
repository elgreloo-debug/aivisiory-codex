<?php
declare(strict_types=1);
require_once __DIR__.'/Shop33.php';
function eight33(int $project):array {
 $base='https://example.org/';
 $cases=[];
 foreach([false,true] as $ok){
  $d=shop33()['shop_after'];
  $r=&$d['schema_review'];
  $r['seller_pages']=[['url'=>$base.'terms','name'=>'ABC','email'=>'help@example.org'],
   ['url'=>$base.'contacts','name'=>'ABC','email'=>$ok?'help@example.org':'other@example.org']];
  $r['compatibility']=['source'=>'https://manufacturer.example/models','pairs'=>[['sku'=>'T1','model'=>'T2','compatible'=>$ok]]];
  $r['feed_price']=$ok?'0.00':'1.00';
  $r['stock_status']=$ok?'InStock':'OutOfStock';
  $r['funnel']=[1,1,1,1];
  foreach(['M11','M18','M22'] as $id){
   $export=['factor'=>$id,'project'=>(string)$project,'source'=>'test-only','captured_at'=>gmdate('Y-m-d\TH:i:s\Z',time()-10)];
   $manifest=$export+['max_age_seconds'=>3600];
   if($id==='M22'){
    $manifest+=['cohort'=>'trial','from'=>'2026-01-01T00:00:00Z','to'=>'2026-01-02T00:00:00Z','funnel'=>$r['funnel']];
    foreach(['view','cart','checkout','purchase'] as $i=>$stage)
     $export['rows'][]=['visit'=>'v1','stage'=>$stage,'event'=>'e'.$i,'cohort'=>'trial','at'=>"2026-01-01T00:00:0".$i."Z"]+($i===3?['order'=>'order1']:[]);
   }else{
    $item=['sku'=>'T1']+($id==='M11'?['variant'=>'red','price'=>$r['feed_price'],'currency'=>'USD']:['warehouse'=>'west','status'=>$r['stock_status']]);
    $manifest+=$item;$export['rows']=[$item];
   }
   $json=json_encode($export,JSON_THROW_ON_ERROR);
   $manifest+=['row_count'=>count($export['rows']),'sha256'=>hash('sha256',$json)];
   $r['exports'][$id]=compact('manifest','json');
  }
  unset($r);
  $cases[$ok?'reference_after':'reference_before']=$d;
  $cases[$ok?'topic_after':'topic_before']=[
   'html'=>'<main><a href="/a">'.($ok?'Автомобиль':'Доставка').'</a><a href="/a"></a>'.($ok?'<a href="/b">B</a>':'').'</main>',
   'target_titles'=>[['url'=>$base.'a','title'=>$ok?'Машина':'Доставка запрещена']],
   'topic_map'=>[['url'=>$base.'page','topic'=>'shop','hub'=>true],
    ['url'=>$base.'a','topic'=>'shop','hub'=>false,'links'=>[$base.'page']],
    ['url'=>$base.'b','topic'=>'shop','hub'=>false,'links'=>[]]]
  ];
 }
 $cases['topic_unknown']=['html'=>'<p>Unrelated</p>','topic_map'=>[['url'=>$base.'page','topic'=>'one','hub'=>false],
  ['url'=>$base.'a','topic'=>'two','hub'=>false,'links'=>[]]]];
 return $cases;
}
