<?php
declare(strict_types=1);
require_once __DIR__.'/PageFactorCases.php';

function sourceFactorCases(bool $after=false):array
{
    $cases=pageFactorCases($after);
    unset($cases['backlinks']);
    foreach($cases as $service=>&$data){
        $ga=$service==='ga4';
        $scope=$ga?['provider'=>'google_ga4','property'=>'properties/123','timezone'=>'UTC',
            'complete'=>true,'sampled'=>false,'filters'=>['campaign'=>'spring','goal'=>'lead','landing'=>true]]:
            $data['_source_context']+['dimensions'=>['date','query','page']];
        $data['_source_context']=$scope;
        $controls=&$data['factor_context'];
        $controls['source']=['property'=>$scope['property'],'timezone'=>$scope['timezone'],
            'request'=>['endpoint'=>$ga?'runReport':'searchAnalytics.query','fields'=>$ga?['date','pageLocation','sessionDefaultChannelGroup','sessions']:['date','query','page','clicks','impressions','position'],
                'status'=>200,'provider_error'=>false,'row_count'=>1],
            'change_date'=>$data['start']];
        if($ga){
            $base=$data;
            unset($base['factor_context']);
            $base['start']=$base['end']=$base['rows'][0]['date']='2026-01-02';
            $base['rows'][0]['converted_sessions']=$base['rows'][0]['conversions']=10;
            $controls['baseline']=$base;
        }else{
            $controls['source']+=['title_before'=>'Old','title_after'=>'Revised'];
            $controls['baseline']['_source_context']=$scope;
            $data['rows'][0]['position']=12;
        }
        unset($controls);
    }
    return $cases;
}
