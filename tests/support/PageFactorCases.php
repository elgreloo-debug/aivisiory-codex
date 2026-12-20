<?php
declare(strict_types=1);
function pageFactorCases(bool $after=false):array
{
    $url='https://example.org/page';
    $time='2026-01-04T12:00:00Z';
    $manifest=['captured_at'=>$time,'max_age_seconds'=>1000000000,'expected_rows'=>1];
    $day='2026-01-03';
    $scope=['property'=>'sc-domain:example.org','timezone'=>'America/Los_Angeles','search_type'=>'web',
        'provider'=>'google_gsc','complete'=>true,'sampled'=>false,'filters'=>[]];
    $window=static fn($date,$clicks,$position)=>['start'=>$date,'end'=>$date,'_source_context'=>$scope,
        'rows'=>[compact('date','clicks','position')+['url'=>$url,'query'=>'tea','impressions'=>1000]]];
    $rival='https://rival.example/tea';
    return [
        'ga4'=>['start'=>$day,'end'=>$day,'currency'=>'USD','rows'=>[
            ['date'=>$day,'url'=>$url,'channel'=>'organic_search','sessions'=>200,'converted_sessions'=>$after?20:0,
             'conversions'=>$after?24:0,'revenue_cents'=>0]],
            'factor_context'=>$manifest+['goal'=>'lead','landing'=>true]],
        'gsc'=>$window($day,$after?60:10,$after?13:12)+['factor_context'=>$manifest+['baseline'=>$window('2026-01-02',20,11)]],
        'backlinks'=>['target_url'=>$url,'observed_at'=>$time,'rows'=>[['source_url'=>'https://a.test/1','target_url'=>$url]],
            'factor_context'=>$manifest+['competitor'=>['target_url'=>$rival,'observed_at'=>$time,'rows'=>[
                ['source_url'=>'https://a.test/x','target_url'=>$rival],
                ['source_url'=>$after?'https://b.test/y':'https://a.test/y','target_url'=>$rival]]]]]
    ];
}
