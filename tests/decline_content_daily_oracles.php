<?php
declare(strict_types=1);
/** Bounded content_daily input/context/quality oracles, no external APIs. */
require_once __DIR__.'/../src/Services/LocalDataProcessors.php';

use AIVisiory\Services\LocalDataProcessors;

function context(): array {
    return [
        'page_url'=>'https://example.com/article',
        'metric'=>'clicks',
        'unit'=>'count',
        'timezone'=>'Europe/Kyiv',
        'period'=>'day',
        'complete'=>true,
        'source'=>'USER_DECLARED',
    ];
}
function points(array $values, string $start='2026-01-01'): array {
    $history=[];
    $day=new DateTimeImmutable($start, new DateTimeZone('UTC'));
    foreach ($values as $value) {
        $history[]=['date'=>$day->format('Y-m-d'),'value'=>$value];
        $day=$day->modify('+1 day');
    }
    return $history;
}
function dataset(array $values=[100,80]): array {
    return ['history'=>points($values),'content_context'=>context()];
}
$passed=0;$failures=[];
function check(string $name, array $input, ?string $expectedError, ?callable $assertion=null): void {
    global $passed,$failures;
    try {
        $result=LocalDataProcessors::run('decline_detection',$input);
        if ($expectedError!==null) throw new RuntimeException("Expected rejection: $expectedError");
        if ($assertion!==null && !$assertion($result)) throw new RuntimeException('Result assertion failed');
        $passed++;
    } catch (InvalidArgumentException $e) {
        if ($expectedError!==null && $e->getMessage()===$expectedError) $passed++;
        else $failures[]="$name: unexpected error ".$e->getMessage();
    } catch (Throwable $e) {
        $failures[]="$name: ".$e->getMessage();
    }
}
check('complete_daily_alert',dataset(),null,static fn($r)=>
    count($r['result']['alerts'])===1
    && $r['result']['alerts'][0]['content_context']['metric']==='clicks'
    && $r['result']['data_quality']['independently_verified']===false);
check('imported_origin',array_merge(dataset(),['_input_origin'=>'USER_IMPORTED']),null,
    static fn($r)=>$r['result']['metrics']['alerts']===1);
check('sampled_suppresses_recommendations',array_merge(dataset(),['_source_context'=>['sampled'=>true]]),null,
    static fn($r)=>$r['result']['data_quality']['recommendations_suppressed']===true
    && $r['result']['data_quality']['reasons'][0]['code']==='DECLARED_SAMPLED');
check('leap_day',array_merge(dataset(),['history'=>points([100,80],'2028-02-28')]),null,
    static fn($r)=>$r['result']['alerts'][0]['comparison_days']===1);
check('zero_count',dataset([0,0]),null,static fn($r)=>count($r['result']['alerts'])===0);
$missing=dataset();unset($missing['content_context']['metric']);
check('missing_metric',$missing,'INVALID_CONTENT_CONTEXT');
$bad=dataset();$bad['content_context']['complete']=false;
check('incomplete_content',$bad,'INVALID_CONTENT_CONTEXT');
$bad=dataset();$bad['content_context']['period']='week';
check('weekly_content',$bad,'INVALID_CONTENT_CONTEXT');
$bad=dataset();$bad['content_context']['source']='GSC_VERIFIED';
check('unverified_provider_claim',$bad,'INVALID_CONTENT_CONTEXT');
$bad=dataset();$bad['content_context']['page_url']='https://example.com/#fragment';
check('url_fragment',$bad,'INVALID_CONTENT_CONTEXT');
$bad=dataset();$bad['content_context']['timezone']='Not/A_Zone';
check('invalid_timezone',$bad,'INVALID_SOURCE_TIMEZONE');
$bad=dataset();$bad['history'][1]['date']='2026-01-03';
check('missing_day',$bad,'INVALID_HISTORY');
$bad=dataset([100,80.5]);
check('fractional_count',$bad,'INVALID_HISTORY');
$bad=dataset();$bad['_source_context']=['complete'=>false];
check('source_incomplete_conflict',$bad,'INVALID_SOURCE_CONTEXT');
$bad=dataset();$bad['_source_context']=['timezone'=>'UTC'];
check('source_timezone_conflict',$bad,'INVALID_SOURCE_TIMEZONE');
$bad=dataset();$bad['_source_context']=['sampled'=>'true'];
check('invalid_sampled_type',$bad,'INVALID_SOURCE_CONTEXT');
$bad=dataset();$bad['_input_origin']='PROVIDER_VERIFIED';
check('invalid_origin',$bad,'INVALID_HISTORY');
$bad=dataset();$bad['unexpected']='ignored?';
check('unknown_input_key',$bad,'INVALID_HISTORY');
// Literal expectations independent of the implementation. Full calendar including DST.
$windows=[
 [[100,90,80,70,60],true],[[100,90,95,80,70],true],[[100,90,90,80,70],true],
 [[100,90,95,85,80],true],[[100,90,95,85,81],false],[[100,90,95,75,80],false],
 [[100,90,80,70],false],[[0,4,3,2,0],false],[[4,3,2,1,0],true],
 [[300,100,90,95,85,81],false],[[1,100,90,95,85,80],true],
 [[100,90,80,70,60,110],false],[[100,90,80,70,80],true],
 [[9007199254740990,8900000000000000,8800000000000000,8700000000000000,7205759403792792],true],
 [[9007199254740990,8900000000000000,8800000000000000,8700000000000000,7205759403792793],false],
 [array_merge(array_fill(0,360,1),[100,90,95,80,70]),true],
];
foreach($windows as $i=>[$values,$expected]){
    $input=dataset($values);
    $input['history']=points($values,'2026-03-27');
    $input['_source_context']=['sampled'=>false];
    check("p05_window_$i",$input,null,static function($r)use($expected,$values){
        $s=$r['result']['sustained_decline']??null;
        return $expected?($s['values']??null)===array_slice($values,-5):$s===null;
    });
}
$trend=dataset([100,90,95,85,80]);
$absent=static fn($r)=>!isset($r['result']['sustained_decline']);
check('p05_unknown_sampling',$trend,null,$absent);
check('p05_sampled',$trend+['_source_context'=>['sampled'=>true]],null,$absent);
$trend['_source_context']=['sampled'=>false];
check('p05_import',$trend+['_input_origin'=>'USER_IMPORTED'],null,static fn($r)=>
    $r['result']['alerts']===[]&&$r['result']['sustained_decline']===['method'=>'p05-five-days-v1',
    'start'=>'2026-01-01','end'=>'2026-01-05','values'=>[100,90,95,85,80]]);
$generic=$trend;unset($generic['content_context']);
check('p05_generic',$generic,null,$absent);
$gap=$trend;$gap['history'][4]['date']='2026-01-06';
check('p05_gap',$gap,'INVALID_HISTORY');
$trend['content_context']['complete']=false;
check('p05_incomplete',$trend,'INVALID_CONTENT_CONTEXT');
$total=18+count($windows)+6;
foreach($failures as $failure)fwrite(STDERR,"FAIL $failure\n");
echo "decline_content_daily_oracles: $passed/$total PASS\n";
exit($failures ? 1 : 0);
