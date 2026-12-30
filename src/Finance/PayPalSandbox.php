<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/PayPalOrderReader.php';

require_once __DIR__.'/PayPalOrderActions.php';
final class PayPalSandbox implements TopUpGateway
{
    use PayPalOrderReader, PayPalOrderActions;
    public const APPROVE='https://www.sandbox.paypal.com/checkoutnow?token=';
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
}
