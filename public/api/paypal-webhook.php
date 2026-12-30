<?php
declare(strict_types=1);
use AIVisiory\Finance\SandboxCheckout;
require_once __DIR__.'/../../src/Finance/PayPalWebhookHttp.php';
require_once __DIR__.'/../../src/Finance/SandboxCheckout.php';

\AIVisiory\Finance\PayPalWebhookHttp::serve('AIVISIORY_PAYPAL_SANDBOX_WEB',
    static fn(PDO $db,array $headers,string $body)=>(new SandboxCheckout($db))->notify($headers,$body,(string)getenv('PAYPAL_SANDBOX_WEBHOOK_ID')));
