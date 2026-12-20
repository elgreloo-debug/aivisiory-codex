<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/BatchImport.php';
use AIVisiory\ServiceWorkbench\{NativeBatchImport,NativeImport};

$header=['period'=>['start'=>'2026-10-01','end'=>'2026-10-31'],
    'request_context'=>['timezone'=>'Europe/Kyiv','filters'=>[],'sampled'=>false,'complete'=>true]];
$cases=0;
foreach(['gsc','ga4'] as $service){
    $h=$header;
    $h['provider']='google_'.$service;
    $h['response']=['rows'=>[]];
    if($service==='gsc'){
        $h['request_context']+=['property'=>'sc-domain:shop.test','dimensions'=>['date','query','page']];
    }else{
        $h['request_context']['property']='properties/123';
        $h['response']+=['dimensionHeaders'=>[['name'=>'date'],['name'=>'pageLocation'],['name'=>'sessionDefaultChannelGroup']],
            'metricHeaders'=>[['name'=>'sessions'],['name'=>'keyEvents'],['name'=>'totalRevenue']],
            'metadata'=>['currencyCode'=>'USD','timeZone'=>'Europe/Kyiv']];
    }
    $batch=($argv[1]??'batch')==='batch';
    $read=static fn($input)=>$batch?NativeBatchImport::describe($service,$input,1):NativeImport::normalize($service,$input);
    if ($read($h)['_source_context']['complete']!==true) throw new RuntimeException('unexpected partial report');
    if ($service==='gsc') {
        foreach (['first_incomplete_date','firstIncompleteDate','first_incomplete_hour','firstIncompleteHour'] as $key) {
            $partial=$h;
            $partial['response']['metadata'][$key]=str_contains(strtolower($key),'date')?'2026-10-30':'2026-10-30T13:00:00-07:00';
            if ($read($partial)['_source_context']['complete']!==false) throw new RuntimeException('fresh data marked final');
            $partial['response']['metadata'][$key]=[];
            try { $read($partial); throw new RuntimeException('accepted malformed boundary'); }
            catch (InvalidArgumentException $e) { if($e->getMessage()!=='INVALID_NATIVE_METADATA') throw $e; }
            ++$cases;
        }
    }
    $omitted=$h;
    unset($omitted['response']['rows']);
    $read($omitted);
    foreach([['error'=>['code'=>429]],['error'=>null],['rows'=>null],['metadata'=>null],['metadata'=>['bad']]] as $bad){
        $input=$h;
        $input['response']=$bad+$h['response'];
        try{$read($input);throw new RuntimeException("Accepted $service ".json_encode($bad));}
        catch(InvalidArgumentException $e){
            if($e->getMessage()!=='INVALID_NATIVE_RESPONSE')throw $e;
        }
        ++$cases;
    }
}
echo "PASS native ".($batch?'batch':'direct')." response guard, $cases rejections and 4 valid headers\n";
