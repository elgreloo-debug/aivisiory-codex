<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/PayPalLiveWebhook.php';
require_once __DIR__.'/PayPalCheckoutFlow.php';
require_once __DIR__.'/PayPalOrderActions.php';
require_once __DIR__.'/FixedJobQuoteRegistry.php';

final class PayPalLiveOrders implements TopUpGateway
{
    use PayPalOrderReader, PayPalOrderActions;
    private const API='https://api-m.paypal.com';
    public const APPROVE='https://www.paypal.com/checkoutnow?token=';

    public static function forOrder(\PDO $db,int $id,int $cents,?\Closure $fixture):self
    {
        if($fixture!==null){
            if(!PayPalLiveWebhook::isolated($db))throw new \DomainException('FIXTURE_DISABLED');
            return new self($fixture,'LIVESELLER001',$id,$cents,'test-only','fake-secret');
        }
        if(!PayPalLiveCheckout::enabled($db))throw new \DomainException('CHECKOUT_DISABLED');
        return new self(self::send(...),(string)getenv('PAYPAL_LIVE_MERCHANT_ID'),$id,$cents,
            (string)getenv('PAYPAL_LIVE_CLIENT_ID'),(string)getenv('PAYPAL_LIVE_CLIENT_SECRET'));
    }
}

final class PayPalLiveCheckout
{
    use PayPalTopUpLookup, PayPalCheckoutFlow;
    private const LIVE=true;

    // Share all price, validity and minimum margin checks with the quote API.
    public static function priceBlocks(string $path):array
    {
        $catalog=json_decode(file_get_contents(__DIR__.'/../../config/services.json'),true,64,JSON_THROW_ON_ERROR);
        $ids=array_column($catalog,'id');
        if(count(array_unique($ids))!==35||count($ids)!==35)throw new \DomainException('INVALID_SERVICE_CATALOG');
        $blocks=[];
        foreach($ids as $id){
            try{FixedJobQuoteRegistry::commercial($id,$path);}
            catch(\DomainException $e){$blocks[$id]=$e->getMessage();}
        }
        return $blocks;
    }

    public static function enabled(\PDO $db):bool
    {
        return getenv('AIVISIORY_PAYPAL_LIVE_CHECKOUT')==='YES'
            && rtrim((string)getenv('AIVISIORY_PUBLIC_URL'),'/')==='https://app.aivisiory.com/aivisiory'
            && strlen((string)getenv('AIVISIORY_QUOTE_SIGNING_SECRET'))>=32
            && PayPalLiveWebhook::enabled($db)
            && self::priceBlocks(__DIR__.'/../../config/verified_fixed_prices.json')===[];
    }

    public function __construct(private \PDO $db,private ?\Closure $fixture=null)
    {
        if(!($fixture===null?self::enabled($db):PayPalLiveWebhook::isolated($db)))
            throw new \DomainException('CHECKOUT_DISABLED');
    }

    private function provider(array $row):PayPalLiveOrders
    {
        return PayPalLiveOrders::forOrder($this->db,(int)$row['id'],(int)$row['amount_cents'],$this->fixture);
    }
}
