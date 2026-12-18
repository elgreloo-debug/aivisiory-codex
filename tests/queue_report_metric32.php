<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobQueue.php';
use AIVisiory\Services\OfflineJobQueue as Q;
function rejectMetric32(array $value):void{
    try{Q::encodeInput($value);}catch(InvalidArgumentException $e){
        if($e->getMessage()==='INPUT_CONTAINS_SECRET')return;
        throw $e;
    }
    throw new RuntimeException('Unexpected secret field acceptance');
}
$key='password_forms_without_post';
foreach([false,true] as $nested){
    $wrap=static function(array $evidence)use($nested):array{
        $checks=['checks'=>[['evidence'=>$evidence]]];
        return ['context'=>['report'=>['result'=>$nested?['detail'=>['diagnostics'=>$checks]]:$checks]]];
    };
    foreach([0,1,99] as $n){
        $data=$wrap([$key=>$n]);
        if(Q::decodeInput(Q::encodeInput($data))!==$data)throw new RuntimeException('Count lost');
    }
    foreach(['0','private',-1,null,true,1.2,['token'=>1]] as $bad)rejectMetric32($wrap([$key=>$bad]));
    foreach(['password','access_token','apiKey','authorization','cookie','secret',$key.'_suffix'] as $bad)
        rejectMetric32($wrap([$key=>0,$bad=>1]));
    rejectMetric32(['data'=>$wrap([$key=>1])]);
}
rejectMetric32([$key=>0]);
echo "PASS frozen report counter and secret isolation\n";
