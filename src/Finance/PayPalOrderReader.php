<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/TopUpGateway.php';
require_once __DIR__.'/PayPalOfflineContract.php';
require_once __DIR__.'/../Platform/ProviderResponseNormalizer.php';
use AIVisiory\Platform\ProviderResponseNormalizer;

// Both environments verify the same order contract. Webhook readers have no order creation or capture methods.
trait PayPalOrderReader
{
    private string $token;
    private function __construct(private \Closure $transport,private string $merchant,
        private int $topup,private int $cents,#[\SensitiveParameter] string $id,#[\SensitiveParameter] string $secret)
    {
        PayPalOfflineContract::orderPayload($topup,$cents);
        if(!preg_match('/^[A-Za-z0-9._-]{6,512}$/D',$merchant))throw new \DomainException('PAYPAL_CONFIG_REQUIRED');
        $this->token=self::authorize($transport,$id,$secret);
    }

    private static function authorize(\Closure $transport,#[\SensitiveParameter] string $id,#[\SensitiveParameter] string $secret):string
    {
        foreach([$id,$secret] as $value){
            if(!preg_match('/^[A-Za-z0-9._-]{6,512}$/D',$value))throw new \DomainException('PAYPAL_CONFIG_REQUIRED');
        }
        [$status,$body]=$transport('POST','/v1/oauth2/token',[
            'Authorization: Basic '.base64_encode($id.':'.$secret),
            'Content-Type: application/x-www-form-urlencoded'
        ],'grant_type=client_credentials');
        if($status!==200)throw new \DomainException('PAYPAL_AUTH_FAILED',(int)$status);
        $auth=ProviderResponseNormalizer::normalize('paypal',$status,$body);
        if(!$auth['ok']||isset($auth['data']['_fixture'])||!isset($auth['data']['token_type'],$auth['data']['expires_in']))
            throw new \DomainException('PAYPAL_AUTH_INVALID');
        return $auth['data']['access_token'];
    }

    private static function send(string $method,string $path,#[\SensitiveParameter] array $headers,string $data):array
    {
        $handle=curl_init(self::API.$path);
        $body='';
        $opts=[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$body){
                if(strlen($body)+strlen($chunk)>524288)return 0;
                $body.=$chunk;
                return strlen($chunk);
            }];
        if($method==='POST')$opts[CURLOPT_POSTFIELDS]=$data;
        if(!curl_setopt_array($handle,$opts)||curl_exec($handle)===false)throw new \RuntimeException('PAYPAL_TRANSPORT_UNCERTAIN');
        return [(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE),$body];
    }

    private function request(string $method,string $path,array $payload=[],?string $requestId=null):array
    {
        $headers=['Authorization: Bearer '.$this->token,'Content-Type: application/json','Prefer: return=representation'];
        if($requestId!==null)$headers[]='PayPal-Request-Id: '.$requestId;
        [$status,$body]=($this->transport)($method,$path,$headers,$payload?json_encode($payload,JSON_THROW_ON_ERROR):'{}');
        if(!in_array($status,[200,201],true))throw new \DomainException('PAYPAL_HTTP_'.$status);
        $response=json_decode($body,true,48,JSON_THROW_ON_ERROR);
        if(!is_array($response)||array_is_list($response)||isset($response['_fixture'])||array_key_exists('error',$response))
            throw new \DomainException('PAYPAL_INVALID_RESPONSE');
        return $response;
    }

    private function bound(array $order,string $id):void
    {
        $units=$order['purchase_units']??null;
        $expected=PayPalOfflineContract::orderPayload($this->topup,$this->cents)['purchase_units'][0];
        if(($order['id']??null)!==$id||($order['intent']??null)!=='CAPTURE'||!is_array($units)||array_keys($units)!==[0]
            ||($units[0]['payee']['merchant_id']??null)!==$this->merchant)
            throw new \DomainException('PAYPAL_ORDER_BINDING');
        foreach(['reference_id','custom_id'] as $key)if(($units[0][$key]??null)!==$expected[$key])
            throw new \DomainException('PAYPAL_TOPUP_BINDING');
        foreach($expected['amount'] as $key=>$value)if(($units[0]['amount'][$key]??null)!==$value)
            throw new \DomainException('PAYPAL_AMOUNT_BINDING');
    }

    private function read(string $id):array
    {
        PayPalOfflineContract::captureRequestId($this->topup,$id);
        $order=$this->request('GET','/v2/checkout/orders/'.$id);
        $this->bound($order,$id);
        return $order;
    }

    /** Cumulative confirmed refunds from a fresh PayPal order, never from browser input. */
    public function refundedCents(string $orderId,string $captureId):int
    {
        $order=$this->read($orderId);
        $payments=$order['purchase_units'][0]['payments']??[];
        $captures=$payments['captures']??[];
        if(count($captures)!==1||($captures[0]['id']??null)!==$captureId)
            throw new \DomainException('PAYPAL_CAPTURE_CONFLICT');
        $status=$captures[0]['status']??null;
        $expected=PayPalOfflineContract::orderPayload($this->topup,$this->cents)['purchase_units'][0]['amount'];
        foreach($expected as $field=>$value){
            if(($captures[0]['amount'][$field]??null)!==$value)throw new \DomainException('PAYPAL_AMOUNT_BINDING');
        }
        if($status==='REFUNDED')return $this->cents;
        if($status!=='PARTIALLY_REFUNDED')return 0;
        $total=0;
        $seen=[];
        foreach($payments['refunds']??[] as $refund){
            if(($refund['status']??null)!=='COMPLETED')continue;
            $id=$refund['id']??'';
            $amount=$refund['amount']??[];
            if(!$id||isset($seen[$id])||($amount['currency_code']??null)!=='USD'
                ||!preg_match('/^([0-9]{1,7})\.([0-9]{2})$/D',$amount['value']??'',$m))
                throw new \DomainException('PAYPAL_REFUND_REVIEW');
            $seen[$id]=true;
            $total+=(int)$m[1]*100+(int)$m[2];
        }
        if($total>=$this->cents)throw new \DomainException('PAYPAL_REFUND_REVIEW');
        return $total;
    }

    private function receipt(array $order,string $id):array
    {
        $payments=$order['purchase_units'][0]['payments']??[];
        if(!empty($payments['refunds']))throw new \DomainException('PAYPAL_REFUND_REVIEW');
        return PayPalOfflineContract::validateCapture($order,$id,$this->cents);
    }

    public function capturedPayment(string $orderId):array
    {
        return $this->receipt($this->read($orderId),$orderId);
    }

    public function signedEvent(array $headers,string $body,string $webhookId):object
    {
        if(!preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$webhookId)||strlen($body)>262144)
            throw new \DomainException('PAYPAL_WEBHOOK_CONFIG');
        $event=json_decode($body,false,40,JSON_THROW_ON_ERROR);
        $payload=['webhook_id'=>$webhookId,'webhook_event'=>$event];
        $headers=array_change_key_case($headers);
        foreach(['auth_algo','cert_url','transmission_id','transmission_sig','transmission_time'] as $field){
            $v=$headers['paypal-'.str_replace('_','-',$field)]??null;
            if(!is_string($v)||trim($v)===''||strlen($v)>4096)throw new \DomainException('PAYPAL_MISSING_SIGNATURE');
            $payload[$field]=$v;
        }
        $verify=$this->request('POST','/v1/notifications/verify-webhook-signature',$payload);
        if(($verify['verification_status']??null)!=='SUCCESS'||!is_object($event))throw new \DomainException('PAYPAL_EVENT_REJECTED');
        return $event;
    }

    public function verifyEvent(array $headers,string $body,string $webhookId,string $orderId):array
    {
        $event=$this->signedEvent($headers,$body,$webhookId);
        if(($event->event_type??null)!=='PAYMENT.CAPTURE.COMPLETED'
            ||($event->resource->supplementary_data->related_ids->order_id??null)!==$orderId)
            throw new \DomainException('PAYPAL_EVENT_REJECTED');
        $receipt=$this->capturedPayment($orderId);
        if(($event->resource->id??null)!==$receipt['capture_id'])throw new \DomainException('PAYPAL_EVENT_MISMATCH');
        return $receipt;
    }
}
