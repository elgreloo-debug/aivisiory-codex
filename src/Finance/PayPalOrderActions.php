<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

trait PayPalOrderActions
{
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
        return $result+['approval'=>self::APPROVE.$result['order_id']];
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
