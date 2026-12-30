<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

require_once __DIR__.'/PayPalOrderReader.php';
require_once __DIR__.'/PayPalNotification.php';

// No create, capture or refund API calls on the notification path.
final class PayPalLiveReader implements TopUpGateway
{
    use PayPalOrderReader;
    private const API='https://api-m.paypal.com';

    public static function verifyRegistration():array
    {
        if(PHP_SAPI!=='cli'||!PayPalLiveWebhook::configured())throw new \DomainException('LIVE_DISABLED');
        return self::registration(self::send(...),(string)getenv('PAYPAL_LIVE_CLIENT_ID'),
            (string)getenv('PAYPAL_LIVE_CLIENT_SECRET'),(string)getenv('PAYPAL_LIVE_WEBHOOK_ID'));
    }

    private static function registration(\Closure $transport,#[\SensitiveParameter] string $id,
        #[\SensitiveParameter] string $secret,string $webhook):array
    {
        $token=self::authorize($transport,$id,$secret);
        [$status,$body]=$transport('GET','/v1/notifications/webhooks/'.rawurlencode($webhook),
            ['Authorization: Bearer '.$token,'Accept: application/json'],'');
        if($status!==200)throw new \DomainException('REGISTRATION_UNAVAILABLE');
        $record=json_decode($body,false,32,JSON_THROW_ON_ERROR);
        if(($record->id??null)!==$webhook||!is_array($record->event_types??null))
            throw new \DomainException('INVALID_REGISTRATION');
        $names=[];
        foreach($record->event_types as $event){
            if(!is_string($event->name??null))throw new \DomainException('INVALID_EVENT');
            $names[]=$event->name;
        }
        $required=array_keys(PayPalLiveWebhook::captureEvents());
        $url=($record->url??null)==='https://app.aivisiory.com/api/paypal/live/webhook';
        $missing=array_values(array_diff($required,$names));
        $extra=count(array_diff($names,$required));
        return ['url_matches'=>$url,'missing_events'=>$missing,'unexpected_events'=>$extra,
            'matches'=>$url&&!$missing&&!$extra];
    }

    public static function forOrder(\PDO $db,int $id,int $cents,?\Closure $fixture):self
    {
        if($fixture!==null){
            if(!PayPalLiveWebhook::isolated($db))throw new \DomainException('FIXTURE_DISABLED');
            return new self($fixture,'LIVESELLER001',$id,$cents,'test-only','fake-secret');
        }
        if(!PayPalLiveWebhook::enabled($db))throw new \DomainException('LIVE_DISABLED');
        return new self(self::send(...),(string)getenv('PAYPAL_LIVE_MERCHANT_ID'),$id,$cents,
            (string)getenv('PAYPAL_LIVE_CLIENT_ID'),(string)getenv('PAYPAL_LIVE_CLIENT_SECRET'));
    }
}

final class PayPalLiveWebhook
{
    use PayPalNotification;
    private const LIVE=true;

    public static function isolated(\PDO $db):bool
    {
        return PHP_SAPI==='cli' && getenv('AIVISIORY_ENV')==='test' && getenv('AIVISIORY_DISPOSABLE_DB')==='YES'
            && $db->query('SELECT DATABASE()')->fetchColumn()==='aivisiory_integration_test';
    }

    public static function configured():bool
    {
        if(getenv('AIVISIORY_ENV')!=='production'||getenv('AIVISIORY_DISPOSABLE_DB')==='YES'
            ||getenv('AIVISIORY_PAYPAL_SANDBOX_WEB')==='YES'||getenv('AIVISIORY_PAYPAL_LIVE_WEBHOOK')!=='YES'
            ||!extension_loaded('curl'))return false;
        $name=(string)getenv('AIVISIORY_PAYPAL_LIVE_DB');
        if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name)||$name==='aivisiory_integration_test')return false;
        foreach(['CLIENT_ID','CLIENT_SECRET','MERCHANT_ID','WEBHOOK_ID'] as $field){
            $value=(string)getenv('PAYPAL_LIVE_'.$field);
            if(!preg_match('/^[A-Za-z0-9._-]{8,512}$/D',$value)||$value===getenv('PAYPAL_SANDBOX_'.$field))return false;
        }
        return true;
    }

    public static function enabled(\PDO $db):bool
    {
        return self::configured()
            && $db->query('SELECT DATABASE()')->fetchColumn()===getenv('AIVISIORY_PAYPAL_LIVE_DB');
    }

    public function __construct(private \PDO $db,private ?\Closure $fixture=null)
    {
        if(!($fixture===null?self::enabled($db):self::isolated($db)))throw new \DomainException('LIVE_DISABLED');
    }

    private function provider(array $row):PayPalLiveReader
    {
        return PayPalLiveReader::forOrder($this->db,(int)$row['id'],(int)$row['amount_cents'],$this->fixture);
    }

    public function notify(array $headers,string $body):string
    {
        return $this->processNotification($headers,$body,$this->fixture?'LIVE_TEST_HOOK':(string)getenv('PAYPAL_LIVE_WEBHOOK_ID'));
    }
}
