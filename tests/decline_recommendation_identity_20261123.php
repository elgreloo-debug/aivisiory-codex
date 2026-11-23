<?php
declare(strict_types=1);
// Only the unit clock is fixed; production algorithms and JSON settings are real.
namespace AIVisiory\ServiceWorkbench { function gmdate(string $format):string {return \gmdate($format,1795392000);} }
namespace {
 require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
 use AIVisiory\ServiceWorkbench\Executor;
 $n=0;$reference=[];$setting=ini_get('serialize_precision');
 $check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new \RuntimeException($why);$n++;};
 try {
  foreach([-1,3,17] as $precision){
   ini_set('serialize_precision',(string)$precision);
   foreach(['en','ru','uk','ua'] as $lang)foreach([false,true] as $imported)foreach([false,true] as $content){
    $ids=[];
    foreach(($content?[7000000000000001,7000000000000002]:[79.981,79.982]) as $index=>$current){
     $previous=$content?9007199254740991:100;
     $data=['history'=>[['date'=>'2026-01-01','value'=>$previous],['date'=>'2026-01-02','value'=>$current]]];
     if($content)$data['content_context']=['page_url'=>'https://example.com/identity','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
     if($imported)$data['_input_origin']='USER_IMPORTED';
     $r=Executor::run('decline_detection',$data,7,$lang);
     $check($r['metrics']['alerts']===1&&count($r['recommendations'])===1,'literal one alert and advice');
     $rec=$r['recommendations'][0];$ids[]=$rec['recommendation_id'];
     $check((float)$rec['evidence']['observations']['current']===(float)$current,'exact advice evidence retained');
     $key=$lang.'|'.(int)$imported.'|'.(int)$content.'|'.$index;
     if($precision===-1)$reference[$key]=$rec['recommendation_id'];
     $check($rec['recommendation_id']===$reference[$key],'same evidence identity independent of serialize_precision');
     $check(ini_get('serialize_precision')===(string)$precision,'caller setting restored');
    }
    $check($ids[0]!==$ids[1],'distinct literal observations require distinct advice identities');
   }
  }
 }finally{if($setting!==false)ini_set('serialize_precision',$setting);}
 echo json_encode(['status'=>'PASS','checks'=>$n,'clock'=>'fixed unit clock','scope'=>'Both decline branches,origins,4locales;distinct nearby observations and identity invariance at serialize_precision -1,3,17;not HTTP/worker/full acceptance']).PHP_EOL;
}
