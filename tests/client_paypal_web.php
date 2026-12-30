<?php
declare(strict_types=1);
use AIVisiory\Finance\{SandboxCheckout,WalletIntegrityAudit,WalletPage,PayPalSandbox};
use AIVisiory\Infrastructure\Db;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
foreach(['Db','Finance/SandboxCheckout','Finance/WalletIntegrityAudit','Finance/WalletPage'] as $file)
    require_once __DIR__.'/../src/'.$file.'.php';
$db=Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
putenv('AIVISIORY_PAYPAL_SANDBOX_WEB');
$n=0;
function check(bool $ok,string $reason):void{
    global $n;
    if(!$ok)throw new RuntimeException($reason);
    ++$n;
}
function reject(Closure $call,string $reason):void{
    try{$call();}catch(Throwable $error){check($error->getMessage()===$reason,$error->getMessage());return;}
    throw new RuntimeException('Expected '.$reason);
}
reject(fn()=>new SandboxCheckout($db),'SANDBOX_DISABLED');
$prefix=strtoupper(bin2hex(random_bytes(7)));
$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$prefix.'@example.invalid']);
$user=(int)$db->lastInsertId();
$orders=[];$valid=true;$captures=0;$lost=false;
$mock=function($method,$path,$headers,$body)use(&$orders,&$valid,&$captures,&$lost,$prefix){
    if($path==='/v1/oauth2/token')return [200,'{"access_token":"mock","token_type":"Bearer","expires_in":300}'];
    if($path==='/v1/notifications/verify-webhook-signature')return [200,json_encode(['verification_status'=>$valid?'SUCCESS':'FAILURE'])];
    if($path==='/v2/checkout/orders'){
        $id=$prefix.count($orders);
        $order=json_decode($body,true);
        check(str_starts_with($order['payment_source']['paypal']['experience_context']['return_url'],'https://app.aivisiory.com/'),'return');
        $order['purchase_units'][0]['payee']=['merchant_id'=>'DEMOSELLER001'];
        $orders[$id]=$order+['id'=>$id,'status'=>'PAYER_ACTION_REQUIRED'];
        return [201,json_encode($orders[$id])];
    }
    $id=explode('/',$path)[4];
    if(!isset($orders[$id]))throw new RuntimeException('unexpected order');
    if($method==='POST'){
        check($path==='/v2/checkout/orders/'.$id.'/capture','capture path');
        ++$captures;
        paid($id);
        if($lost)throw new RuntimeException('PAYPAL_TRANSPORT_UNCERTAIN');
    }
    return [200,json_encode($orders[$id])];
};
function paid(string $id):void{
    global $orders;
    $orders[$id]['status']='COMPLETED';
    $unit=&$orders[$id]['purchase_units'][0];
    $unit['payments']['captures']=[['id'=>'C'.$id,'status'=>'COMPLETED','amount'=>$unit['amount'],'final_capture'=>true]];
}
$checkout=new SandboxCheckout($db,$mock);
$key=bin2hex(random_bytes(16));
$start=fn($amount)=>$checkout->begin($user,$amount,$key,'ru');
reject(fn()=>$start('9.99'),'INVALID_TOPUP_AMOUNT');
$id=$start('10.00');
check($start('10')===$id&&count($orders)===1,'duplicate create');
reject(fn()=>$start('11'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>$checkout->confirm($user+1,$id),'TOPUP_NOT_FOUND');
reject(fn()=>$checkout->confirm($user,$id),'PAYPAL_APPROVAL_REQUIRED');
$wallet=(int)$db->query("SELECT id FROM wallet_accounts WHERE user_id=$user")->fetchColumn();
$balance=fn()=>(int)$db->query("SELECT available_cents FROM wallet_accounts WHERE id=$wallet")->fetchColumn();
$send=function($id,$status,$event,$capture=null)use($checkout,$prefix){
    $headers=array_fill_keys(['paypal-auth-algo','paypal-cert-url','paypal-transmission-id','paypal-transmission-sig','paypal-transmission-time'],'mock');
    $body=json_encode(['id'=>$prefix.$event,'event_type'=>'PAYMENT.CAPTURE.'.$status,
        'resource'=>['status'=>$status,'id'=>$capture??'C'.$id,'supplementary_data'=>['related_ids'=>['order_id'=>$id]]]]);
    return $checkout->notify($headers,$body,'WEBHOOK_TEST');
};
$valid=false;
reject(fn()=>$send($id,'COMPLETED',1),'PAYPAL_EVENT_REJECTED');
$valid=true;
check($send($id,'PENDING',2)==='PENDING'&&$balance()===0,'pending');
check($send($id,'DECLINED',3)==='DECLINED'&&$balance()===0,'declined');
$orders[$id]['status']='APPROVED';
$unit=&$orders[$id]['purchase_units'][0];
$unit['amount']['value']='99.00';
reject(fn()=>$checkout->confirm($user,$id),'PAYPAL_AMOUNT_BINDING');
$unit['amount']['value']='10.00';
check(!$checkout->confirm($user,$id)['replayed']&&$balance()===1000,'credit');
check($checkout->confirm($user,$id)['replayed']&&$captures===1,'capture once');
reject(fn()=>$send($id,'COMPLETED',4,'wrong'),'INVALID_CAPTURE');
check($send($id,'COMPLETED',4)==='COMPLETED'&&$balance()===1000,'webhook after credit');
check($send($id,'COMPLETED',4)==='REPLAY','duplicate');
reject(fn()=>$send($id,'PENDING',4),'EVENT_CONFLICT');
reject(fn()=>$send($id,'PENDING',3),'EVENT_CONFLICT');
$unit['payments']['captures'][0]['status']='PARTIALLY_REFUNDED';
$unit['payments']['refunds']=[['id'=>'R1','status'=>'COMPLETED','amount'=>['value'=>'3.05','currency_code'=>'USD']]];
check($send($id,'REFUNDED',5)==='REFUNDED'&&$balance()===695,'partial refund');
check($send($id,'REFUNDED',6)==='REFUNDED'&&$balance()===695,'same cumulative refund');
$unit['payments']['captures'][0]['status']='REFUNDED';
check($send($id,'REFUNDED',7)==='REFUNDED'&&$balance()===0,'full refund');
check($send($id,'REVERSED',8)==='REVERSED'&&$balance()===0,'no double debit');
$id=$checkout->begin($user,'11',bin2hex(random_bytes(16)),'uk');
paid($id);
check($send($id,'COMPLETED',9)==='COMPLETED'&&$balance()===1100,'webhook first');
check($checkout->confirm($user,$id)['replayed']&&$balance()===1100,'browser second');
check($send($id,'REVERSED',10)==='REVIEW'&&$balance()===1100,'unconfirmed reversal');
$orders[$id]['purchase_units'][0]['payments']['captures'][0]['status']='REFUNDED';
check($send($id,'REVERSED',10)==='REVERSED'&&$balance()===0,'confirmed reversal');
check($send($id,'COMPLETED',11)==='COMPLETED'&&$balance()===0,'late payment notification');
$id=$checkout->begin($user,'12',bin2hex(random_bytes(16)),'en');
$orders[$id]['status']='APPROVED';
$lost=true;
reject(fn()=>$checkout->confirm($user,$id),'PAYPAL_TRANSPORT_UNCERTAIN');
check($balance()===0,'uncertain capture');
check(!$checkout->confirm($user,$id)['replayed']&&$captures===2&&$balance()===1200,'recover without duplicate capture');
check(WalletIntegrityAudit::inspect($db,$wallet)['ok'],'ledger integrity');
foreach(['ru','uk','en'] as $lang){
    $data=['rows'=>[],'topups'=>[],'available_cents'=>0,'reserved_cents'=>0,'next'=>0];
    check(!str_contains(WalletPage::render($data,$lang,'csrf'),'paypal_start'),'disabled');
    $data['sandbox']=['pending'=>[['provider_order_id'=>$id,'amount_cents'=>1100]],'selected'=>$id,'notice'=>'retry'];
    $html=WalletPage::render($data,$lang,'csrf');
    check(str_contains($html,'paypal_confirm')&&str_contains($html,'paypal_start')&&str_contains($html,'sandbox.paypal.com'),'checkout');
}
echo "PayPal sandbox fixture + MySQL PASS $n checks\n";
