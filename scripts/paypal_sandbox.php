<?php
declare(strict_types=1);
use AIVisiory\Finance\{PayPalSandbox,WalletTopUpRepository as Wallet};
use AIVisiory\Infrastructure\Db;
if(PHP_SAPI!=='cli')exit(77);
ini_set('zend.exception_ignore_args','1');
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Finance/PayPalSandbox.php';
require_once __DIR__.'/../src/Finance/WalletTopUpRepository.php';
try{
    if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
        ||getenv('AIVISIORY_PAYPAL_SANDBOX_APPROVED')!=='YES')throw new DomainException('SANDBOX_DISABLED');
    $action=$argv[1]??'';
    if($action==='auth'){
        // The constructor obtains a sandbox token. No order or database access.
        PayPalSandbox::connect(1,1000);
        echo "SANDBOX_AUTHENTICATED_NO_PAYMENT\n";
        exit;
    }
    $user=filter_var($argv[2]??null,FILTER_VALIDATE_INT);
    if(!$user||$user<1||!in_array($action,['create','capture','reconcile','event'],true))
        throw new DomainException('USAGE_CREATE_CAPTURE_RECONCILE_EVENT');
    if(PayPalSandbox::configuration()['missing_or_invalid'])throw new DomainException('PAYPAL_CONFIG_REQUIRED');
    $db=Db::connect();
    if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')throw new DomainException('TEST_DB_REQUIRED');
    if($action==='create'){
        $cents=Wallet::amount($argv[3]??null);
        $intent=Wallet::create($db,$user,$cents,$argv[4]??'');
        $id=$intent['id'];
    }else $id=filter_var($argv[3]??null,FILTER_VALIDATE_INT);
    $query=$db->prepare("SELECT t.* FROM wallet_topups t JOIN wallet_accounts a ON t.wallet_id=a.id WHERE t.id=? AND a.user_id=?");
    $query->execute([$id,$user]);
    $row=$query->fetch();
    if(!$row||$row['state']!=='PENDING')throw new DomainException('PENDING_TOPUP_REQUIRED');
    $order=$row['provider_order_id'];
    if($action==='create'&&$order){
        $result=['approval'=>'https://www.sandbox.paypal.com/checkoutnow?token='.rawurlencode($order)];
    }else{
        $client=PayPalSandbox::connect($id,(int)$row['amount_cents']);
        if($action==='create'){
            $result=$client->createOrder();
            Wallet::attachOrder($db,$user,$id,$result['order_id']);
        }else{
            if(!$order)throw new DomainException('PAYMENT_ORDER_REQUIRED');
            if($action==='capture')$client->capture($order);
            if($action==='event'){
                $in=json_decode(stream_get_contents(STDIN,350000),true,12,JSON_THROW_ON_ERROR);
                $client->verifyEvent($in['headers'],$in['body'],(string)getenv('PAYPAL_SANDBOX_WEBHOOK_ID'),$order);
            }
            $result=Wallet::complete($db,$user,$id,$client);
        }
    }
    echo json_encode(['sandbox'=>true,'topup'=>$id]+$result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'CHECK_CONFIGURATION_OR_RESPONSE';
    fwrite(STDERR,"SANDBOX: ".$code."\n");
    exit(1);
}
