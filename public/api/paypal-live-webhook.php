<?php
declare(strict_types=1);
use AIVisiory\Finance\PayPalLiveWebhook;
require_once __DIR__.'/../../src/Finance/PayPalWebhookHttp.php';
require_once __DIR__.'/../../src/Finance/PayPalLiveWebhook.php';

\AIVisiory\Finance\PayPalWebhookHttp::serve('AIVISIORY_PAYPAL_LIVE_WEBHOOK',
    static fn(PDO $db,array $headers,string $body)=>(new PayPalLiveWebhook($db))->notify($headers,$body));
