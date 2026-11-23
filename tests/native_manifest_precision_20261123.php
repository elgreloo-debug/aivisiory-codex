<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/NativeBatchImport.php';
use AIVisiory\ServiceWorkbench\NativeBatchImport as N;
$old=ini_get('serialize_precision');$n=0;$reference=[];$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);$n++;};
try{
 foreach([-1,3,17] as $precision){ini_set('serialize_precision',(string)$precision);
  foreach(['gsc','ga4'] as $service){$hashes=[];
   foreach([1.23456,1.23457] as $index=>$filter){
    $request=['property'=>'sc-domain:example.org','timezone'=>'UTC','filters'=>['minimum'=>$filter],'complete'=>true,'sampled'=>false];
    if($service==='gsc')$request['dimensions']=['date','query','page'];else{$request['dimensions']=['date','pageLocation','sessionDefaultChannelGroup'];$request['metrics']=['sessions','conversions','totalRevenue'];}
    $header=['provider'=>$service==='gsc'?'google_gsc':'google_ga4','period'=>['start'=>'2026-01-01','end'=>'2026-01-02'],'request_context'=>$request,'response'=>['rows'=>[],'rowCount'=>2]];if($service==='ga4'){$header['response']['dimensionHeaders']=array_map(static fn($name)=>['name'=>$name],$request['dimensions']);$header['response']['metricHeaders']=array_map(static fn($name)=>['name'=>$name],$request['metrics']);$header['response']['metadata']=['currencyCode'=>'USD','timeZone'=>'UTC'];}
    $m=N::describe($service,$header,2);$hash=$m['_native']['header_sha256'];$hashes[]=$hash;$key=$service.'-'.$index;if($precision===-1)$reference[$key]=$hash;
    $check($hash===$reference[$key],'manifest identity invariant under numeric serialization settings');$check($m['_source_context']['filters']['minimum']===$filter,'exact declared filter retained');
    $reordered=array_reverse($header,true);$reordered['request_context']=array_reverse($request,true);$check(N::describe($service,$reordered,2)['_native']['header_sha256']===$hash,'object key order invariant');$check(ini_get('serialize_precision')===(string)$precision,'caller setting retained');
   }
   $check($hashes[0]!==$hashes[1],'different declared numeric scopes have different manifests');
  }
 }
}finally{if($old!==false)ini_set('serialize_precision',$old);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Native GSC/GA4 manifest identity at serialize_precision-1/3/17;different literal filters,object key order,caller restoration;no provider authentication or customer imports']).PHP_EOL;
