<?php
declare(strict_types=1);
require_once __DIR__.'/Shop33.php';
function storeFlow33():array {
 $cases=[];
 foreach([false,true] as $ok){
  $d=shop33()['shop_after'];
  $r=&$d['schema_review'];
  foreach(['registration','quote','lead'] as $key){
   $log=['form'=>$r[$key],'request'=>$key,'steps'=>[]];
   foreach([[422,0,''],[201,1,'A'],[409,1,'A']] as [$status,$total,$receipt])
    $log['steps'][]=compact('status','total','receipt')+['request'=>$key];
   if($key==='registration'&&!$ok)$log['steps'][0]['total']=1;
   if($key==='quote')$log+=['sku'=>'T1','quantity'=>2,'received_sku'=>'T1','received_quantity'=>$ok?2:3];
   if($key==='lead'&&!$ok)$log['steps'][2]['total']=2;
   $r['journeys'][$key]=$log;
  }
  $r['journeys']['catalog']=['url'=>$r['catalog'],'status'=>200,'sku'=>'T1','received_sku'=>'T1',
   'links'=>['https://example.org/page'],'item_url'=>'https://example.org/page','item_status'=>$ok?200:404];
  $r['journeys']['checkout']=['url'=>$r['checkout'],'status'=>200,'sku'=>'T1','received_sku'=>$ok?'T1':'T2'];
  $cases[$ok?'flow_after':'flow_before']=$d;
  unset($r);
 }
 return $cases;
}
