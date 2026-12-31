<?php
declare(strict_types=1);
use AIVisiory\Finance\{PayPalLiveWebhook,PayPalOfflineContract,WalletTopUpRepository as Wallet,WalletIntegrityAudit,SandboxCheckout};
use AIVisiory\Infrastructure\Db;
use AIVisiory\Finance\{WalletReadRepository,WalletPage};

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
foreach(['Db','Finance/PayPalLiveWebhook','Finance/WalletIntegrityAudit','Finance/SandboxCheckout','Finance/WalletReadRepository','Finance/WalletPage'] as $file)
    require_once __DIR__.'/../src/'.$file.'.php';
$db=Db::connect();
if(!PayPalLiveWebhook::isolated($db))exit(77);
function expectLive(bool $ok):void{
    if(!$ok)throw new RuntimeException('Failed line '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
function rejectLive(Closure $call,string $reason):void{
    try{$call();}catch(DomainException|InvalidArgumentException $e){
        if($e->getMessage()!==$reason)throw $e;
        return;
    }
    throw new RuntimeException('Expected '.$reason);
}
putenv('AIVISIORY_PAYPAL_LIVE_WEBHOOK=YES');
rejectLive(fn()=>new PayPalLiveWebhook($db),'LIVE_DISABLED');
$prefix=strtoupper(bin2hex(random_bytes(10)));
$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$prefix.'@example.invalid']);
$user=(int)$db->lastInsertId();
$id=Wallet::create($db,$user,1000,'live:'.$prefix)['id'];
$order='ORDER'.$prefix;
$capture='CAP'.$prefix;
Wallet::attachOrder($db,$user,$id,$order);
$sandbox=Wallet::create($db,$user,1000,'web:'.$prefix)['id'];
Wallet::attachOrder($db,$user,$sandbox,'SB'.$order);
$wallet=(int)$db->query("SELECT id FROM wallet_accounts WHERE user_id=$user")->fetchColumn();
$balance=fn()=>(int)$db->query("SELECT available_cents FROM wallet_accounts WHERE id=$wallet")->fetchColumn();
$receipt=['id'=>$order,'status'=>'COMPLETED']+PayPalOfflineContract::orderPayload($id,1000);
$unit=&$receipt['purchase_units'][0];
$unit['payee']=['merchant_id'=>'LIVESELLER001'];
$unit['payments']['captures']=[['id'=>$capture,'status'=>'COMPLETED','amount'=>$unit['amount'],'final_capture'=>true]];
$valid=false;
$transport=function($method,$path,$headers,$body)use(&$valid,&$receipt,$order){
    if($method==='POST'&&$path==='/v1/oauth2/token')return [200,'{"access_token":"mock","token_type":"Bearer","expires_in":300}'];
    if($method==='POST'&&$path==='/v1/notifications/verify-webhook-signature'){
        expectLive(json_decode($body,true)['webhook_id']==='LIVE_TEST_HOOK');
        return [200,json_encode(['verification_status'=>$valid?'SUCCESS':'FAILURE'])];
    }
    if($method==='GET'&&$path==='/v2/checkout/orders/'.$order)return [200,json_encode($receipt)];
    throw new RuntimeException('Unexpected PayPal operation');
};
$live=new PayPalLiveWebhook($db,$transport);
$headers=array_fill_keys(['paypal-auth-algo','paypal-cert-url','paypal-transmission-id','paypal-transmission-sig','paypal-transmission-time'],'mock');
$body=fn($type,$num,$target=null)=>json_encode(['id'=>$prefix.$num,'event_type'=>'PAYMENT.CAPTURE.'.$type,
    'resource'=>['id'=>$capture,'status'=>$type,'supplementary_data'=>['related_ids'=>['order_id'=>$target??$order]]]]);
$history=function(string $label)use($db,$user):void{
    $data=WalletReadRepository::read($db,$user);
    expectLive(str_contains(WalletPage::render($data,'ru','test'),$label));
};
$done=$body('COMPLETED',1);
rejectLive(fn()=>$live->notify([],$done),'PAYPAL_MISSING_SIGNATURE');
rejectLive(fn()=>$live->notify($headers,$done),'PAYPAL_EVENT_REJECTED');
$valid=true;
rejectLive(fn()=>$live->notify($headers,$body('COMPLETED',1,'SB'.$order)),'WRONG_PAYMENT_ENVIRONMENT');
rejectLive(fn()=>(new SandboxCheckout($db,$transport))->notify($headers,$done,'SANDBOX_HOOK'),'WRONG_PAYMENT_ENVIRONMENT');
rejectLive(fn()=>$live->notify($headers,$body('COMPLETED',2,'UNKNOWNORDER')),'TOPUP_NOT_FOUND');
$unit['payee']['merchant_id']='DIFFERENT';
rejectLive(fn()=>$live->notify($headers,$done),'PAYPAL_ORDER_BINDING');
$unit['payee']['merchant_id']='LIVESELLER001';
$unit['amount']['value']='12.00';
rejectLive(fn()=>$live->notify($headers,$done),'PAYPAL_AMOUNT_BINDING');
$unit['amount']['value']='10.00';
rejectLive(fn()=>$live->notify($headers,str_replace($capture,'OTHER_CAPTURE',$done)),'INVALID_CAPTURE');
expectLive($live->notify($headers,$body('PENDING',3))==='PENDING');
expectLive($live->notify($headers,$body('DECLINED',4))==='DECLINED'&&$balance()===0);
$history('Платёж отклонён');
expectLive($live->notify($headers,$done)==='COMPLETED'&&$balance()===1000);
$history('Завершено');
expectLive($live->notify($headers,$done)==='REPLAY'&&$balance()===1000);
rejectLive(fn()=>$live->notify($headers,$body('PENDING',1)),'EVENT_CONFLICT');
$unit['payments']['captures'][0]['status']='PARTIALLY_REFUNDED';
$unit['payments']['refunds']=[['id'=>'R1','status'=>'COMPLETED','amount'=>['value'=>'3.05','currency_code'=>'USD']]];
$refund=json_encode(['id'=>$prefix.'5','event_type'=>'PAYMENT.CAPTURE.REFUNDED',
    'resource'=>['id'=>'REFUND001','links'=>[['rel'=>'up','href'=>'https://api.paypal.com/v2/payments/captures/'.$capture]]]]);
rejectLive(fn()=>$live->notify($headers,str_replace('api.paypal','api.sandbox.paypal',$refund)),'INVALID_REFERENCE');
expectLive($live->notify($headers,$refund)==='REFUNDED'&&$balance()===695);
$history('Частичный возврат $3.05');
expectLive($live->notify($headers,$refund)==='REPLAY'&&$balance()===695);
expectLive($live->notify($headers,$body('REVERSED',6))==='REVIEW'&&$balance()===695);
$unit['payments']['captures'][0]['status']='REFUNDED';
expectLive($live->notify($headers,$body('REVERSED',6))==='REVERSED'&&$balance()===0);
expectLive($live->notify($headers,$body('COMPLETED',7))==='COMPLETED'&&$balance()===0);
$history('Полный возврат $10.00');
expectLive(WalletIntegrityAudit::inspect($db,$wallet)['ok']);
echo "PASS PayPal Live webhook contract, isolated MySQL, simulated provider, five events, replay and ledger\n";
