<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once dirname(__DIR__).'/Platform/OfflineProviderTransport.php';

/** PayPal Orders/capture wire contract only. This class never contacts PayPal or moves money. */
final class PayPalOfflineContract {
 public static function orderPayload(int $topupId,int $amountCents):array {
  if($topupId<1||$amountCents<1000||$amountCents>100000000)throw new \InvalidArgumentException('INVALID_TOPUP_INTENT');
  return ['intent'=>'CAPTURE','purchase_units'=>[['reference_id'=>'topup_'.$topupId,'custom_id'=>'topup_'.$topupId,'amount'=>['currency_code'=>'USD','value'=>self::decimal($amountCents)]]]];
 }
 public static function orderRequestId(int $topupId):string {
  if($topupId<1)throw new \InvalidArgumentException('INVALID_TOPUP_ID');
  return 'aiv-topup-order-'.$topupId;
 }
 public static function captureRequestId(int $topupId,string $orderId):string {
  if($topupId<1||!self::id($orderId))throw new \InvalidArgumentException('INVALID_PAYMENT_ORDER');
  return 'aiv-topup-capture-'.$topupId.'-'.substr(hash('sha256',$orderId),0,16);
 }
 public static function validateOrder(array $response,int $topupId,int $amountCents):array {
  $expected=self::orderPayload($topupId,$amountCents);
  $unit=$response['purchase_units'][0]??null;
  if(!is_array($response['purchase_units']??null)||!array_is_list($response['purchase_units'])||count($response['purchase_units'])!==1||!self::id($response['id']??null)||($response['status']??null)!=='CREATED'||($response['intent']??null)!=='CAPTURE'||!is_array($unit)||($unit['custom_id']??null)!==$expected['purchase_units'][0]['custom_id']||($unit['reference_id']??null)!==$expected['purchase_units'][0]['reference_id']||($unit['amount']['currency_code']??null)!=='USD'||($unit['amount']['value']??null)!==$expected['purchase_units'][0]['amount']['value'])throw new \DomainException('PAYPAL_ORDER_INTENT_MISMATCH');
  return ['order_id'=>$response['id'],'status'=>'CREATED','reference_id'=>$unit['reference_id'],'amount_cents'=>$amountCents,'currency'=>'USD'];
 }
 /** Convert a full, single completed capture into the receipt expected by TopUpGateway. */
 public static function validateCapture(array $response,string $expectedOrderId,int $expectedAmountCents):array {
  $unit=$response['purchase_units'][0]??null;$captures=$unit['payments']['captures']??null;
  if(!is_array($response['purchase_units']??null)||!array_is_list($response['purchase_units'])||count($response['purchase_units'])!==1||($captures[0]['final_capture']??null)!==true||!self::id($expectedOrderId)||!is_array($captures)||!array_is_list($captures)||count($captures)!==1)throw new \DomainException('PAYPAL_CAPTURE_SHAPE_INVALID');
  $capture=$captures[0];$amount=$capture['amount']??[];
  $cents=is_array($amount)?self::parseDecimal($amount['value']??null):null;
  if($expectedAmountCents<1000||$expectedAmountCents>100000000||($response['id']??null)!==$expectedOrderId||($response['status']??null)!=='COMPLETED'||($capture['status']??null)!=='COMPLETED'||!self::id($capture['id']??null)||($amount['currency_code']??null)!=='USD'||$cents!==$expectedAmountCents)throw new \DomainException('PAYPAL_CAPTURE_RECEIPT_MISMATCH');
  return ['status'=>'COMPLETED','currency'=>'USD','order_id'=>$expectedOrderId,'capture_id'=>$capture['id'],'amount_cents'=>$cents];
 }
 /** Fixture runner is deterministic, labeled, and has no DB/wallet side effects. */
 public static function mockCheckout(int $topupId,int $amountCents,?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $template=$transport===null;
  $transport??=new \AIVisiory\Platform\OfflineProviderTransport();
  $request=['method'=>'POST','path'=>'/v2/checkout/orders','body'=>self::orderPayload($topupId,$amountCents),'idempotency_header'=>'PayPal-Request-Id','idempotency_key'=>self::orderRequestId($topupId),'send_allowed'=>false,'network_called'=>false];
  $order=$transport->request('paypal.create_order');
  if(($order['body']['_fixture']['provider']??null)!=='paypal'||($order['body']['_fixture']['money_moved']??null)!==false)throw new \DomainException('PAYPAL_FIXTURE_REQUIRED');
  // Bind only the bundled placeholder. Never rewrite replies from an injected transport.
  if($template&&($order['body']['purchase_units'][0]['reference_id']??null)==='fixture-topup'){
   $order['body']['purchase_units']=$request['body']['purchase_units'];
  }
  if(!in_array($order['http_status'],[200,201],true))throw new \DomainException('PAYPAL_ORDER_FAILED');
  $validatedOrder=self::validateOrder($order['body'],$topupId,$amountCents);
  $capture=$transport->request('paypal.capture_order');
  if(($capture['body']['_fixture']['provider']??null)!=='paypal'||($capture['body']['_fixture']['money_moved']??null)!==false)throw new \DomainException('PAYPAL_FIXTURE_REQUIRED');
  if(!in_array($capture['http_status'],[200,201],true))throw new \DomainException('PAYPAL_CAPTURE_FAILED');
  if($template){
   $mock=&$capture['body']['purchase_units'][0]['payments']['captures'][0];
   $mock['amount']=$request['body']['purchase_units'][0]['amount'];
   $mock['final_capture']=true;
   unset($mock);
  }
  $receipt=self::validateCapture($capture['body'],$validatedOrder['order_id'],$amountCents);
  return ['status'=>'DEMO_NOT_LIVE','order'=>$validatedOrder,'capture_receipt'=>$receipt,'order_request'=>$request,'capture_request'=>['method'=>'POST','path'=>'/v2/checkout/orders/{id}/capture','idempotency_header'=>'PayPal-Request-Id','idempotency_key'=>self::captureRequestId($topupId,$validatedOrder['order_id']),'send_allowed'=>false,'network_called'=>false],'fixture_only'=>true,'money_moved'=>false,'wallet_changed'=>false,'billing_eligible'=>false];
 }
 private static function id(mixed $value):bool{return is_string($value)&&preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$value)===1;}
 private static function decimal(int $cents):string{return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
 private static function parseDecimal(mixed $value):?int {
  if(!is_string($value)||!preg_match('/^(0|[1-9][0-9]{0,7})\\.([0-9]{2})$/D',$value,$m))return null;
  return (int)$m[1]*100+(int)$m[2];
 }
}
