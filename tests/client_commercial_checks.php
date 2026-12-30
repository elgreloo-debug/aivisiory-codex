<?php
declare(strict_types=1);
use AIVisiory\Finance\{PayPalLiveReader,PayPalLiveWebhook};
require_once __DIR__.'/../src/Finance/PayPalLiveWebhook.php';
function expectCommercial(bool $pass):void{
    if(!$pass)throw new LogicException('Commercial check failed');
}
$base=['id'=>'WEBHOOK001','url'=>'https://app.aivisiory.com/api/paypal/live/webhook',
    'event_types'=>array_map(fn($s)=>['name'=>'PAYMENT.CAPTURE.'.$s],
        ['COMPLETED','PENDING','REFUNDED','REVERSED','DECLINED'])];
$run=static function(array $record,int $code=200):array{
    $calls=[];
    $send=static function($method,$path,$headers,$data)use(&$calls,$record,$code){
        $calls[]=$method.' '.$path;
        if(count($calls)===1)return [200,'{"access_token":"dummy","token_type":"Bearer","expires_in":300}'];
        expectCommercial($headers[0]==='Authorization: Bearer dummy'&&$data==='');
        return [$code,json_encode($record,JSON_THROW_ON_ERROR)];
    };
    try{
        return (new ReflectionMethod(PayPalLiveReader::class,'registration'))->invoke(null,$send,'test-client','fake-secret','WEBHOOK001');
    }finally{
        expectCommercial($calls===['POST /v1/oauth2/token','GET /v1/notifications/webhooks/WEBHOOK001']);
    }
};
expectCommercial($run($base)['matches']);
expectCommercial(!$run(['url'=>'https://app.aivisiory.com/api/paypal/webhook']+$base)['matches']);
foreach($base['event_types'] as $i=>$event){
    $row=$base;
    array_splice($row['event_types'],$i,1);
    expectCommercial($run($row)['missing_events']===[$event['name']]);
}
$row=$base;
$row['event_types'][]=['name'=>'PRIVATE_VALUE'];
$result=$run($row);
expectCommercial(!$result['matches']&&!str_contains(json_encode($result),'PRIVATE_VALUE'));
foreach([[['id'=>'OTHER']+$base,200],[$base,401],[['event_types'=>[null]]+$base,200]] as [$row,$code]){
    try{$run($row,$code);throw new LogicException('Invalid registration accepted');}catch(DomainException){}
}
foreach(['api_preflight.php --commercial','api_preflight.php --live','paypal_live_readiness.php --verify-registration'] as $command){
    [$script,$flag]=explode(' ',$command);
    $child=proc_open([PHP_BINARY,__DIR__.'/../scripts/'.$script,$flag],[1=>['pipe','w']],$pipes,null,
        ['AIVISIORY_ENV'=>'test','PAYPAL_LIVE_CLIENT_SECRET'=>'PRIVATE_VALUE','LD_LIBRARY_PATH'=>(string)getenv('LD_LIBRARY_PATH'),
        'PHP_INI_SCAN_DIR'=>(string)getenv('PHP_INI_SCAN_DIR'),'PHPRC'=>(string)getenv('PHPRC')]);
    $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    expectCommercial(proc_close($child)===2&&!str_contains($out,'PRIVATE_VALUE'));
    $response=json_decode($out,true,64,JSON_THROW_ON_ERROR);
    if($flag==='--verify-registration'){
        expectCommercial(!$response['configured']&&!$response['registration_checked']&&!$response['payment_tested']&&!$response['delivery_tested']);
    }else{
        expectCommercial($response['services']===35&&!$response['network_called']&&!$response['authentication_verified']);
        foreach(['groq_jobs','groq_format','dataforseo_file'] as $key)
            expectCommercial(isset($response['configuration'][$key])===($flag==='--commercial'));
    }
}
echo "PASS commercial preflight, Live webhook registration, offline transport and redaction\n";
