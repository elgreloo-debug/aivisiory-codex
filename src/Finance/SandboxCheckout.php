<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

require_once __DIR__.'/PayPalSandbox.php';
require_once __DIR__.'/PayPalNotification.php';

final class SandboxCheckout
{
    use PayPalNotification;
    private const LIVE=false;

    public function __construct(private \PDO $db, private ?\Closure $fixture=null)
    {
        if ($fixture===null ? !PayPalSandbox::webEnabled($db) :
            (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
             ||$db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')) {
            throw new \DomainException('SANDBOX_DISABLED');
        }
    }

    private function provider(array $row):PayPalSandbox
    {
        $args=[(int)$row['id'],(int)$row['amount_cents']];
        return $this->fixture ? PayPalSandbox::simulate($this->fixture,...$args) : PayPalSandbox::forWeb($this->db,...$args);
    }

    public function begin(int $user,mixed $amount,string $key,string $lang):string
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new \InvalidArgumentException('INVALID_KEY');
        $intent=WalletTopUpRepository::create($this->db,$user,WalletTopUpRepository::amount($amount),'web:'.$key);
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
        $gateway=$this->provider($row);
        if($row['state']==='PENDING')$gateway->capture($order);
        return WalletTopUpRepository::complete($this->db,$user,(int)$row['id'],$gateway);
    }

    public function notify(array $headers,string $body,string $webhook):string
    {
        return $this->processNotification($headers,$body,$webhook);
    }
}
