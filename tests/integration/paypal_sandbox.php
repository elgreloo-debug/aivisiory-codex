<?php
declare(strict_types=1);
use AIVisiory\Finance\{PayPalOfflineContract as Contract,PayPalSandbox,WalletTopUpRepository as Wallet};
require_once __DIR__.'/../../src/Finance/PayPalSandbox.php';
require_once __DIR__.'/../../src/Finance/WalletTopUpRepository.php';
require_once __DIR__.'/../../src/Db.php';
if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$db=AIVisiory\Infrastructure\Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
function checkPay(bool $ok):void{if(!$ok)throw new RuntimeException('Failed line '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);}
function deniedPay(Closure $fn):void{
    try{$fn();}catch(DomainException|UnexpectedValueException $e){return;}
    throw new RuntimeException('Expected rejection at '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
putenv('AIVISIORY_PAYPAL_SANDBOX_APPROVED');
deniedPay(fn()=>PayPalSandbox::connect(1,1000));
$nonce=bin2hex(random_bytes(10));
$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$nonce.'@example.invalid']);
$user=(int)$db->lastInsertId();
$id=Wallet::create($db,$user,1037,$nonce)['id'];
$orderId='ORDER'.$nonce;
$captureId='CAP'.$nonce;
$order=['id'=>$orderId,'status'=>'CREATED']+Contract::orderPayload($id,1037);
$order['purchase_units'][0]['payee']=['merchant_id'=>'DEMOSELLER001'];
$signature='FAILURE';
$writes=0;
$send=static function($method,$path,$headers,$body)use(&$order,&$signature,&$writes,$id,$orderId,$captureId){
    if($path==='/v1/oauth2/token'){
        checkPay($method==='POST'&&$body==='grant_type=client_credentials'&&str_starts_with($headers[0],'Authorization: Basic '));
        return [200,'{"access_token":"fixtureToken","token_type":"Bearer","expires_in":600}'];
    }
    checkPay($headers[0]==='Authorization: Bearer fixtureToken');
    if($path==='/v1/notifications/verify-webhook-signature'){
        checkPay(json_decode($body,true)['webhook_id']==='WEBHOOK123');
        return [200,json_encode(['verification_status'=>$signature])];
    }
    if($path==='/v2/checkout/orders'){
        checkPay($method==='POST'&&json_decode($body,true)===Contract::orderPayload($id,1037));
        checkPay(in_array('PayPal-Request-Id: '.Contract::orderRequestId($id),$headers,true));
        return [201,json_encode($order)];
    }
    if($path==='/v2/checkout/orders/'.$orderId.'/capture'){
        checkPay($method==='POST'&&$body==='{}'&&in_array('PayPal-Request-Id: '.Contract::captureRequestId($id,$orderId),$headers,true));
        $writes++;
        $order['status']='COMPLETED';
        $order['purchase_units'][0]['payments']['captures']=[['id'=>$captureId,'amount'=>$order['purchase_units'][0]['amount'],
            'final_capture'=>true,'status'=>'COMPLETED']];
        return [201,json_encode($order)];
    }
    checkPay($method==='GET'&&$path==='/v2/checkout/orders/'.$orderId);
    return [200,json_encode($order)];
};
foreach([401,403,429,500,503] as $status)deniedPay(fn()=>PayPalSandbox::simulate(fn()=>[$status,'{}'],$id,1037));
$client=PayPalSandbox::simulate($send,$id,1037);
$result=$client->createOrder();
checkPay($result['order_id']===$orderId);
Wallet::attachOrder($db,$user,$id,$orderId);
deniedPay(fn()=>$client->capture($orderId));
deniedPay(fn()=>Wallet::complete($db,$user+1,$id,$client));
$order['status']='APPROVED';
$copy=$order;
foreach([['payee','merchant_id','WRONGSELLER'],['amount','currency_code','EUR'],['amount','value','10.36']] as [$part,$field,$bad]){
    $order['purchase_units'][0][$part][$field]=$bad;
    deniedPay(fn()=>$client->capture($orderId));
    $order=$copy;
}
checkPay($writes===0);
// Lost provider response: reconcile by GET instead of dispatching another payment.
$lost=PayPalSandbox::simulate(static function($method,$path,$headers,$body)use($send){
    $reply=$send($method,$path,$headers,$body);
    if(str_ends_with($path,'/capture'))throw new RuntimeException('TIMEOUT');
    return $reply;
},$id,1037);
try{$lost->capture($orderId);throw new RuntimeException('Missing timeout');}
catch(RuntimeException $e){checkPay($e->getMessage()==='TIMEOUT');}
checkPay($client->capturedPayment($orderId)['capture_id']===$captureId);
$client->capture($orderId);
checkPay($writes===1);
$copy=$order;
foreach(['final_capture'=>false,'status'=>'PENDING','id'=>''] as $key=>$value){
    $order['purchase_units'][0]['payments']['captures'][0][$key]=$value;
    deniedPay(fn()=>Wallet::complete($db,$user,$id,$client));
    $order=$copy;
}
unset($order['purchase_units'][0]['payments']['captures'][0]['final_capture']);
deniedPay(fn()=>Wallet::complete($db,$user,$id,$client));
$order=$copy;
$order['purchase_units'][0]['payments']['refunds']=[['status'=>'COMPLETED']];
deniedPay(fn()=>Wallet::complete($db,$user,$id,$client));
$order=$copy;
$headers=array_fill_keys(['paypal-auth-algo','paypal-cert-url','paypal-transmission-id','paypal-transmission-sig','paypal-transmission-time'],'fixture');
$event=json_encode(['event_type'=>'PAYMENT.CAPTURE.COMPLETED','resource'=>['id'=>$captureId,'supplementary_data'=>['related_ids'=>['order_id'=>$orderId]]]]);
deniedPay(fn()=>$client->verifyEvent($headers,$event,'WEBHOOK123',$orderId));
$signature='SUCCESS';
deniedPay(fn()=>$client->verifyEvent([], $event,'WEBHOOK123',$orderId));
deniedPay(fn()=>$client->verifyEvent($headers,str_replace($captureId,'UNRELATED',$event),'WEBHOOK123',$orderId));
$balance=fn()=>(int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id=$user")->fetchColumn();
checkPay($balance()===0);
foreach([false,true] as $replay){
    $client->verifyEvent($headers,$event,'WEBHOOK123',$orderId);
    checkPay(Wallet::complete($db,$user,$id,$client)['replayed']===$replay);
}
checkPay($balance()===1037&&$writes===1);
echo "PASS simulated PayPal, fail closed, seller, signed-event contract, replay, single MySQL credit\n";
