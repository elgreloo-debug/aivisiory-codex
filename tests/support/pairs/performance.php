<?php
declare(strict_types=1);
use AIVisiory\Google\OfflinePageSpeed;

function pairPerformance(string $id,array $args):array
{
    if($id==='C21')return [OfflinePageSpeed::blockingMs($args[0]),['tasks'=>count($args[0])]];
    if($id==='C18'){
        [$device,$kind]=explode('-',$args[0]);
        $slots=OfflinePageSpeed::lcp($device,$kind,$args[1],$args[2]);
        return [$slots['desktop_field_p75_ms'],$slots];
    }
    $url='https://shop.test/p';
    $http=$id==='O03'?$args[0]:200;
    $device=$id==='O03'?($args[1]??'mobile'):$args[0];
    $lab=['configSettings'=>['formFactor'=>$device],'requestedUrl'=>$url,'finalUrl'=>$url,
        'fetchTime'=>'2026-01-01T00:00:00.000Z',
        'categories'=>['performance'=>['score'=>$id==='O03'?$args[2]/100:0.8]]];
    if($id==='C17')$lab['audits']['largest-contentful-paint']=['numericUnit'=>'millisecond','numericValue'=>$args[1]];
    $body=json_encode(['lighthouseResult'=>$lab],JSON_THROW_ON_ERROR);
    $result=OfflinePageSpeed::read($http,$body,$url,$device);
    return [$id==='O03'?$result['score_percent']:$result['lcp']['mobile_lab_ms'],$result];
}
