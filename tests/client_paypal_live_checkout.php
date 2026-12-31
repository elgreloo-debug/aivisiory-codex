<?php
declare(strict_types=1);
use AIVisiory\Finance\{PayPalLiveCheckout,PayPalLiveWebhook,SandboxCheckout,WalletPage,WalletIntegrityAudit};
use AIVisiory\Infrastructure\Db;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
foreach(['Db','Finance/PayPalLiveCheckout','Finance/SandboxCheckout','Finance/WalletPage','Finance/WalletIntegrityAudit'] as $file)
    require_once __DIR__.'/../src/'.$file.'.php';
$db=Db::connect();
if(!PayPalLiveWebhook::isolated($db))exit(77);
function demand(bool $ok):void{
    if(!$ok)throw new RuntimeException('Failed at '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
function refuses(Closure $fn,string $reason):void{
    try{$fn();}catch(Throwable $e){if($e->getMessage()!==$reason)throw $e;return;}
    throw new RuntimeException('Expected '.$reason);
}
putenv('AIVISIORY_PAYPAL_LIVE_WEBHOOK=YES');
putenv('AIVISIORY_PAYPAL_LIVE_CHECKOUT=YES');
refuses(fn()=>new PayPalLiveCheckout($db),'CHECKOUT_DISABLED');
$prices=tempnam(sys_get_temp_dir(),'quote');
try{
    $blocks=PayPalLiveCheckout::priceBlocks($prices);
    demand(count($blocks)===35);
    $items=array_fill_keys(array_keys($blocks),['verified'=>true,'billing_model'=>'FIXED_PRICE','currency'=>'USD',
        'client_price_cents'=>10,'cost_reference'=>'receipt-123','max_variable_cost_micro_usd'=>30000,'valid_until_utc'=>gmdate('Y-m-d')]);
    file_put_contents($prices,json_encode(['services'=>$items]));
    demand(!PayPalLiveCheckout::priceBlocks($prices));
    $items['page_seo']['max_variable_cost_micro_usd']++;
    file_put_contents($prices,json_encode(['services'=>$items]));
    demand(PayPalLiveCheckout::priceBlocks($prices)===['page_seo'=>'MARGIN_BELOW_TARGET']);
    $items['page_seo']['valid_until_utc']='2020-01-01';
    file_put_contents($prices,json_encode(['services'=>$items]));
    demand(PayPalLiveCheckout::priceBlocks($prices)===['page_seo'=>'STALE_PRICE']);
}finally{unlink($prices);}
$key=bin2hex(random_bytes(16));
$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$key.'@example.invalid']);
$user=(int)$db->lastInsertId();
$orderId='PAY'.strtoupper($key);
$order=null;
$captures=$creates=0;
$transport=function($method,$path,$headers,$body)use(&$order,&$captures,&$creates,$orderId){
    if($path==='/v1/oauth2/token')return [200,'{"access_token":"mock","token_type":"Bearer","expires_in":300}'];
    if($path==='/v1/notifications/verify-webhook-signature')return [200,'{"verification_status":"SUCCESS"}'];
    if($method==='POST'){
        demand(str_contains(implode(',',$headers),'PayPal-Request-Id: aiv-topup-'));
        if($path==='/v2/checkout/orders'){
            ++$creates;
            $order=json_decode($body,true)+['id'=>$orderId,'status'=>'PAYER_ACTION_REQUIRED'];
            $unit=&$order['purchase_units'][0];
            demand($unit['amount']===['currency_code'=>'USD','value'=>'10.25']);
            $unit['payee']=['merchant_id'=>'LIVESELLER001'];
            demand($order['payment_source']['paypal']['experience_context']['user_action']==='CONTINUE');
            return [201,json_encode($order)];
        }
        demand($path==='/v2/checkout/orders/'.$orderId.'/capture');
        ++$captures;
        $order['status']='COMPLETED';
        $unit=&$order['purchase_units'][0];
        $unit['payments']['captures']=[['id'=>'C'.$orderId,'status'=>'COMPLETED','amount'=>$unit['amount'],'final_capture'=>true]];
        throw new RuntimeException('PAYPAL_TRANSPORT_UNCERTAIN');
    }
    demand($method==='GET'&&$path==='/v2/checkout/orders/'.$orderId);
    return [200,json_encode($order)];
};
$client=new PayPalLiveCheckout($db,$transport);
refuses(fn()=>$client->begin($user,'9.99',$key,'ru'),'INVALID_TOPUP_AMOUNT');
demand($client->begin($user,'10.25',$key,'ru')===$orderId);
demand($client->begin($user,'10.25',$key,'ru')===$orderId&&$creates===1);
refuses(fn()=>$client->begin($user,'10.26',$key,'ru'),'IDEMPOTENCY_CONFLICT');
refuses(fn()=>$client->confirm($user+1,$orderId),'TOPUP_NOT_FOUND');
refuses(fn()=>(new SandboxCheckout($db,$transport))->confirm($user,$orderId),'WRONG_PAYMENT_ENVIRONMENT');
refuses(fn()=>$client->confirm($user,$orderId),'PAYPAL_APPROVAL_REQUIRED');
$order['status']='APPROVED';
$balance=fn()=>(int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id=$user")->fetchColumn();
refuses(fn()=>$client->confirm($user,$orderId),'PAYPAL_TRANSPORT_UNCERTAIN');
demand($balance()===0);
demand(!$client->confirm($user,$orderId)['replayed']&&$balance()===1025);
demand($client->confirm($user,$orderId)['replayed']&&$captures===1);
$headers=array_fill_keys(['paypal-auth-algo','paypal-cert-url','paypal-transmission-id','paypal-transmission-sig','paypal-transmission-time'],'mock');
$body=json_encode(['id'=>'EV'.$key,'event_type'=>'PAYMENT.CAPTURE.COMPLETED','resource'=>['status'=>'COMPLETED','id'=>'C'.$orderId,
    'supplementary_data'=>['related_ids'=>['order_id'=>$orderId]]]]);
$hook=new PayPalLiveWebhook($db,$transport);
demand($hook->notify($headers,$body)==='COMPLETED'&&$hook->notify($headers,$body)==='REPLAY'&&$balance()===1025);
$wallet=(int)$db->query("SELECT id FROM wallet_accounts WHERE user_id=$user")->fetchColumn();
demand(WalletIntegrityAudit::inspect($db,$wallet)['ok']);
foreach(['en','ru','ua'] as $lang){
    $html=WalletPage::render(['rows'=>[],'topups'=>[],'available_cents'=>0,'reserved_cents'=>0,'next'=>0,
        'live'=>['pending'=>[['provider_order_id'=>$orderId,'amount_cents'=>1025]],'selected'=>$orderId,'notice'=>'']],$lang,'csrf');
    demand(substr_count($html,'wallet-credit-notice')===1);
    demand(str_contains($html,'paypal_live_confirm')&&str_contains($html,'paypal_live_start')&&str_contains($html,'10.25'));
    demand(str_contains($html,'https://www.paypal.com/checkoutnow?token='.$orderId)&&!str_contains($html,'Sandbox'));
}
echo "PASS isolated Live Checkout contract, simulated transport, MySQL, price guards, retry and webhook\n";
