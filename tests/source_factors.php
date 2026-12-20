<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/support/SourceFactorCases.php';
use AIVisiory\ServiceWorkbench\Executor;

$n=0;
$expect=static function($actual,$expected,string $case)use(&$n){
    if($actual!==$expected)throw new RuntimeException($case.' '.json_encode([$actual,$expected]));
    ++$n;
};
$report=static function($s,$data){
    $result=Executor::run($s,$data,1,'en',['url'=>'https://example.org/page']);
    $values=[];
    foreach($result['checks'] as $row)if(array_key_exists('value',$row['evidence']??[]))
        $values[$row['code']]=$row['evidence']['value'];
    return $values;
};
$reject=static function($s,$data)use($report,&$n){
    try{$report($s,$data);}catch(InvalidArgumentException){++$n;return;}
    throw new RuntimeException('Unexpected acceptance '.$s);
};
foreach([false,true] as $after)foreach(sourceFactorCases($after) as $s=>$d){
    $ga=$s==='ga4';
    $id=$ga?'P14':'K09';
    $metric=$ga?'O02':'O01';
    $v=$report($s,$d);
    $expect($v[$metric],$ga?200:true,$metric);
    $expect($v['O14'],true,'same scope');
    $expect($v['O17'],true,'valid response');
    $expect($v[$id],$ga?($after?5.0:-5.0):($after?4.0:-1.0),$id);
    foreach(['status'=>429,'provider_error'=>true,'row_count'=>2,'fields'=>['events']] as $key=>$value){
        $bad=$d;$bad['factor_context']['source']['request'][$key]=$value;
        $v=$report($s,$bad);
        $expect($v['O17'],false,$key);
        $expect($v[$metric],null,$key);
        $expect($v[$id],null,$key);
    }
    $bad=$d;$bad['rows']=[];$bad['factor_context']['source']['request']['row_count']=0;
    $bad['factor_context']['expected_rows']=0;
    $v=$report($s,$bad);
    $expect($v['O17'],true,'empty success');
    $expect($v[$metric],null,'empty');
    $bad=$d;unset($bad['factor_context']['source']['request']);
    $expect($report($s,$bad)['O17'],null,'missing response');
    foreach(['property'=>'other','timezone'=>'Europe/Kyiv'] as $key=>$value){
        $bad=$d;$bad['factor_context']['source'][$key]=$value;
        $reject($s,$bad);
    }
    foreach(['property'=>'other','timezone'=>'Europe/Kyiv','filters'=>['campaign'=>'winter'],'complete'=>false,'sampled'=>true] as $key=>$value){
        $bad=$d;$bad['factor_context']['baseline']['_source_context'][$key]=$value;
        $v=$report($s,$bad);
        $expect($v['O14'],false,$key);
        $expect($v[$id],null,$key);
    }
    $bad=$d;$bad['factor_context']['captured_at']='2026-01-03T23:59:59Z';
    $expect($report($s,$bad)['O14'],false,'unfinished');
    $bad=$d;$bad['factor_context']['baseline']['start']='2026-01-01';
    $expect($report($s,$bad)['O14'],false,'different duration');
    $bad=$d;$bad['factor_context']['source']['change_date']='2026-01-02';
    $expect($report($s,$bad)[$id],null,'change before period');
    $bad=$d;$bad['factor_context']['baseline']['rows'][0]['url']='https://example.org/elsewhere';
    $reject($s,$bad);
    $bad=$d;unset($bad['rows'][0][$ga?'sessions':'query']);
    $reject($s,$bad);
    if($ga){
        foreach(['goal'=>'purchase','landing'=>false] as $key=>$value){
            $bad=$d;$bad['factor_context'][$key]=$value;
            $expect($report($s,$bad)[$id],null,$key);
        }
        $bad=$d;$bad['rows'][0]['converted_sessions']=null;
        $expect($report($s,$bad)[$id],null,'missing converted sessions');
        $bad=$d;$bad['rows'][0]['sessions']=$bad['rows'][0]['converted_sessions']=0;
        $v=$report($s,$bad);
        $expect($v['O02'],0,'explicit zero');
        $expect($v[$id],null,'zero denominator');
    }else{
        $bad=$d;$bad['rows'][0]['position']=12.01;
        $expect($report($s,$bad)[$id],null,'rank shift');
        $bad=$d;$bad['factor_context']['source']['title_before']='Revised';
        $expect($report($s,$bad)[$id],null,'same title');
        $bad=$d;$bad['_source_context']['dimensions']=['date','page'];
        $reject($s,$bad);
        $bad=$d;$bad['rows'][0]['query']='another';
        $expect($report($s,$bad)[$id],null,'query mismatch');
        $bad=$d;$bad['rows'][0]['impressions']=$bad['rows'][0]['clicks']=0;
        $bad['rows'][0]['position']=null;
        $expect($report($s,$bad)[$id],null,'no impressions');
        foreach(['sc-domain:ample.org','https://example.org.evil/','https://example.org/other/'] as $property){
            $bad=$d;$bad['_source_context']['property']=$bad['factor_context']['source']['property']=$property;
            $reject($s,$bad);
        }
    }
}
echo "PASS $n source factor checks\n";
