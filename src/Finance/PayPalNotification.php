<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/WalletTopUpRepository.php';

trait PayPalNotification
{
    private function lookup(string $where,array $params):array
    {
        $stmt=$this->db->prepare("SELECT t.*,w.user_id FROM wallet_topups t
            JOIN wallet_accounts w ON w.id=t.wallet_id WHERE $where AND t.currency='USD' AND w.currency='USD'");
        $stmt->execute($params);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: throw new \DomainException('TOPUP_NOT_FOUND');
    }

    private function processNotification(array $headers,string $body,string $webhook):string
    {
        $raw=json_decode($body,true,40,JSON_THROW_ON_ERROR);
        $resource=$raw['resource']??[];
        $order=$resource['supplementary_data']['related_ids']['order_id']??null;
        $capture=$resource['supplementary_data']['related_ids']['capture_id']??null;
        if(($raw['event_type']??'')==='PAYMENT.CAPTURE.REVERSED')$capture=$resource['id']??null;
        // Some refund notifications reference the capture only through an up link.
        // Extract just its ID. Never follow URLs supplied in a notification.
        $host=self::LIVE?'paypal':'sandbox\.paypal';
        if($capture===null && ($raw['event_type']??'')==='PAYMENT.CAPTURE.REFUNDED' && is_array($resource['links']??null)){
            foreach($resource['links'] as $link){
                if(($link['rel']??'')==='up' && is_string($link['href']??null)
                    && preg_match('~^https://api(?:-m)?\.'.$host.'\.com/v2/payments/captures/([A-Za-z0-9_-]{8,128})$~D',$link['href'],$match)){
                    $capture=$match[1];
                    break;
                }
            }
        }
        $id=$raw['id']??null;
        if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$id))throw new \InvalidArgumentException('INVALID_EVENT');
        if(is_string($order)&&preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$order)){
            $row=$this->lookup('t.provider_order_id=?',[$order]);
        }elseif(is_string($capture)&&preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$capture)){
            $row=$this->lookup('t.provider_capture_id=?',[$capture]);
            $order=$row['provider_order_id'];
        }else throw new \InvalidArgumentException('INVALID_REFERENCE');
        if(str_starts_with($row['idempotency_key'],'live:')!==self::LIVE)
            throw new \DomainException('WRONG_PAYMENT_ENVIRONMENT');
        $gateway=$this->provider($row);
        $event=$gateway->signedEvent($headers,$body,$webhook);
        $type=match($event->event_type??null){
            'PAYMENT.CAPTURE.COMPLETED'=>'COMPLETED',
            'PAYMENT.CAPTURE.PENDING'=>'PENDING',
            'PAYMENT.CAPTURE.DECLINED'=>'DECLINED',
            'PAYMENT.CAPTURE.REFUNDED'=>'REFUNDED',
            'PAYMENT.CAPTURE.REVERSED'=>'REVERSED',
            default=>throw new \InvalidArgumentException('UNSUPPORTED_EVENT')
        };
        $provider=(self::LIVE?'pp-live:':'pp-sb:').$row['id'];
        $digest=hash('sha256',$body);
        $stmt=$this->db->prepare('SELECT payload_sha256,verification_state FROM payment_webhook_events WHERE provider=? AND provider_event_id=?');
        $stmt->execute([$provider,$id]);
        if($prior=$stmt->fetch(\PDO::FETCH_ASSOC)){
            if(!hash_equals($prior['payload_sha256'],$digest))throw new \DomainException('EVENT_CONFLICT');
            if($prior['verification_state']!=='REVIEW')return 'REPLAY';
        }
        $total=0;
        if($type==='COMPLETED'){
            if(($event->resource->status??null)!=='COMPLETED')throw new \DomainException('INVALID_CAPTURE');
            // Journal late notifications without reviving refunded payments.
            if($row['state']==='COMPLETED'){
                if($row['provider_capture_id']!==($event->resource->id??null))throw new \DomainException('INVALID_CAPTURE');
            }else{
                $expected=$event->resource->id??null;
                if(!is_string($expected)||$expected==='')throw new \DomainException('INVALID_CAPTURE');
                WalletTopUpRepository::complete($this->db,(int)$row['user_id'],(int)$row['id'],$gateway,$expected);
            }
        }elseif(in_array($type,['REFUNDED','REVERSED'],true)){
            if(!$row['provider_capture_id']||($capture!==null&&$capture!==$row['provider_capture_id']))
                throw new \DomainException('CAPTURE_UNRESOLVED');
            $total=$gateway->refundedCents($order,$row['provider_capture_id']);
            if(!$total||($type==='REVERSED'&&$total!==(int)$row['amount_cents']))$type='REVIEW';
        }
        // No network requests while holding wallet locks. A crash after credit is safe to retry.
        $db=$this->db;
        $db->beginTransaction();
        try{
            $q=$db->prepare('SELECT available_cents FROM wallet_accounts WHERE id=? FOR UPDATE');
            $q->execute([$row['wallet_id']]);
            $available=$q->fetchColumn();
            if($available===false)throw new \DomainException('WALLET_NOT_FOUND');
            $stmt->execute([$provider,$id]);
            $prior=$stmt->fetch(\PDO::FETCH_ASSOC);
            if($prior&&!hash_equals($prior['payload_sha256'],$digest))throw new \DomainException('EVENT_CONFLICT');
            if($prior&&$prior['verification_state']!=='REVIEW'){
                $db->commit();
                return 'REPLAY';
            }
            if($total>0&&$type!=='REVIEW'){
                if(!WalletTopUpRepository::applyProviderReturn($db,(int)$row['id'],$row['provider_capture_id'],$total,self::LIVE))$type='REVIEW';
            }
            $db->prepare('INSERT INTO payment_webhook_events(provider,provider_event_id,verification_state,payload_sha256,processed_at)
                VALUES(?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE verification_state=?,processed_at=UTC_TIMESTAMP()')
                ->execute([$provider,$id,$type,$digest,$type]);
            $db->commit();
            return $type;
        }catch(\Throwable $e){
            if($db->inTransaction())$db->rollBack();
            throw $e;
        }
    }
}
