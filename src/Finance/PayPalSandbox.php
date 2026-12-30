<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/PayPalOrderReader.php';

final class PayPalSandbox implements TopUpGateway
{
    use PayPalOrderReader;
    private const API='https://api-m.sandbox.paypal.com';

    private static function isolated():void
    {
        if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')
            throw new \DomainException('SANDBOX_ONLY');
    }

    public static function simulate(\Closure $transport,int $topup,int $cents):self
    {
        self::isolated();
        return new self($transport,'DEMOSELLER001',$topup,$cents,'test-only','fake-secret');
    }

    public static function configuration():array
    {
        $invalid=[];
        foreach(['PAYPAL_SANDBOX_CLIENT_ID','PAYPAL_SANDBOX_CLIENT_SECRET','PAYPAL_SANDBOX_MERCHANT_ID'] as $name)
            if(!preg_match('/^[A-Za-z0-9._-]{6,512}$/D',(string)getenv($name)))$invalid[]=$name;
        return ['missing_or_invalid'=>$invalid,
            'webhook_id_present'=>(bool)preg_match('/^[A-Za-z0-9_-]{8,128}$/D',(string)getenv('PAYPAL_SANDBOX_WEBHOOK_ID')),
            'sandbox_approved'=>getenv('AIVISIORY_PAYPAL_SANDBOX_APPROVED')==='YES',
            'live_enabled'=>false];
    }

    public static function webEnabled(\PDO $db):bool
    {
        $config=self::configuration();
        return getenv('AIVISIORY_ENV')==='test' && getenv('AIVISIORY_DISPOSABLE_DB')==='YES'
            && getenv('AIVISIORY_PAYPAL_SANDBOX_WEB')==='YES' && $config['sandbox_approved']
            && !$config['missing_or_invalid'] && $config['webhook_id_present'] && extension_loaded('curl')
            && $db->query('SELECT DATABASE()')->fetchColumn()==='aivisiory_integration_test';
    }

    public static function forWeb(\PDO $db,int $topup,int $cents):self
    {
        if(!self::webEnabled($db))throw new \DomainException('SANDBOX_DISABLED');
        return new self(self::send(...),(string)getenv('PAYPAL_SANDBOX_MERCHANT_ID'),$topup,$cents,
            (string)getenv('PAYPAL_SANDBOX_CLIENT_ID'),(string)getenv('PAYPAL_SANDBOX_CLIENT_SECRET'));
    }

    public static function connect(int $topup,int $cents):self
    {
        self::isolated();
        if(getenv('AIVISIORY_PAYPAL_SANDBOX_APPROVED')!=='YES')throw new \DomainException('SANDBOX_DISABLED');
        return new self(self::send(...),(string)getenv('PAYPAL_SANDBOX_MERCHANT_ID'),$topup,$cents,
            (string)getenv('PAYPAL_SANDBOX_CLIENT_ID'),(string)getenv('PAYPAL_SANDBOX_CLIENT_SECRET'));
    }

    public function createOrder(?string $locale=null):array
    {
        $payload=PayPalOfflineContract::orderPayload($this->topup,$this->cents);
        if($locale!==null){
            if(!in_array($locale,['en','uk','ru'],true))throw new \InvalidArgumentException('INVALID_LANGUAGE');
            $url='https://app.aivisiory.com/aivisiory/dashboard/wallet?lang='.$locale;
            $payload['payment_source']['paypal']['experience_context']=[
                'shipping_preference'=>'NO_SHIPPING','user_action'=>'CONTINUE',
                'return_url'=>$url.'&paypal=return','cancel_url'=>$url.'&paypal=cancel'
            ];
        }
        $order=$this->request('POST','/v2/checkout/orders',$payload,
            PayPalOfflineContract::orderRequestId($this->topup));
        if($locale!==null && !isset($order['purchase_units']) && is_string($order['id']??null)){
            $order=$this->read($order['id']);
        }
        if($locale!==null && ($order['status']??null)==='PAYER_ACTION_REQUIRED')$order['status']='CREATED';
        $result=PayPalOfflineContract::validateOrder($order,$this->topup,$this->cents);
        $this->bound($order,$result['order_id']);
        // Construct the approval link on a fixed host. Never navigate to arbitrary response URLs.
        return $result+['approval'=>'https://www.sandbox.paypal.com/checkoutnow?token='.$result['order_id']];
    }

    /** Explicit capture only. After timeout use capturedPayment before deciding on another attempt. */
    public function capture(string $id):array
    {
        $order=$this->read($id);
        if(($order['status']??null)==='COMPLETED')return $this->receipt($order,$id);
        if(($order['status']??null)!=='APPROVED'||!empty($order['purchase_units'][0]['payments']))
            throw new \DomainException('PAYPAL_APPROVAL_REQUIRED');
        $reply=$this->request('POST','/v2/checkout/orders/'.$id.'/capture',[],
            PayPalOfflineContract::captureRequestId($this->topup,$id));
        if(($reply['id']??null)!==$id||($reply['status']??null)!=='COMPLETED')
            throw new \DomainException('PAYPAL_CHECK_CAPTURE');
        return $this->capturedPayment($id);
    }

}
