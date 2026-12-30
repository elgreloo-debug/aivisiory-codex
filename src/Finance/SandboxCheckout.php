<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

require_once __DIR__.'/PayPalSandbox.php';
require_once __DIR__.'/PayPalNotification.php';

require_once __DIR__.'/PayPalCheckoutFlow.php';
final class SandboxCheckout
{
    use PayPalNotification, PayPalCheckoutFlow;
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

    public function notify(array $headers,string $body,string $webhook):string
    {
        return $this->processNotification($headers,$body,$webhook);
    }
}
