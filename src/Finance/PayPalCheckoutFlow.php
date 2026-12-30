<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/WalletTopUpRepository.php';

trait PayPalCheckoutFlow
{
    public function begin(int $user,mixed $amount,string $key,string $lang):string
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new \InvalidArgumentException('INVALID_KEY');
        $intent=WalletTopUpRepository::create($this->db,$user,WalletTopUpRepository::amount($amount),(self::LIVE?'live:':'web:').$key);
        $row=$this->lookup('t.id=? AND w.user_id=?',[$intent['id'],$user]);
        if($row['state']!=='PENDING')throw new \DomainException('ALREADY_PAID');
        if($row['provider_order_id'])return $row['provider_order_id'];
        $order=$this->provider($row)->createOrder($lang);
        WalletTopUpRepository::attachOrder($this->db,$user,(int)$row['id'],$order['order_id']);
        return $order['order_id'];
    }

    public function confirm(int $user,string $order):array
    {
        $row=$this->lookup('t.provider_order_id=? AND w.user_id=?',[$order,$user]);
        if(str_starts_with($row['idempotency_key'],'live:')!==self::LIVE)
            throw new \DomainException('WRONG_PAYMENT_ENVIRONMENT');
        $gateway=$this->provider($row);
        if($row['state']==='PENDING')$gateway->capture($order);
        return WalletTopUpRepository::complete($this->db,$user,(int)$row['id'],$gateway);
    }
}
