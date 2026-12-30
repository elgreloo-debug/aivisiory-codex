<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
// Run the offline diagnostic under a minimal synthetic environment. No DB or API access.
$env=['PHPRC'=>getenv('PHPRC')?:'','LD_LIBRARY_PATH'=>getenv('LD_LIBRARY_PATH')?:'',
    'AIVISIORY_ENV'=>'production','AIVISIORY_PAYPAL_LIVE_WEBHOOK'=>'YES','AIVISIORY_PAYPAL_LIVE_DB'=>'fixture',
    'AIVISIORY_PAYPAL_LIVE_CHECKOUT'=>'YES','AIVISIORY_QUOTE_SIGNING_SECRET'=>str_repeat('x',32),
    'AIVISIORY_PUBLIC_URL'=>'https://app.aivisiory.com/aivisiory'];
foreach(['CLIENT_ID','CLIENT_SECRET','MERCHANT_ID','WEBHOOK_ID'] as $key)$env['PAYPAL_LIVE_'.$key]='offline-fixture-'.$key;
foreach([[],['AIVISIORY_DISPOSABLE_DB'=>'YES'],['AIVISIORY_PAYPAL_SANDBOX_WEB'=>'YES'],
    ['PAYPAL_SANDBOX_CLIENT_SECRET'=>$env['PAYPAL_LIVE_CLIENT_SECRET']],['PAYPAL_LIVE_WEBHOOK_ID'=>'']] as $override){
    $p=proc_open([PHP_BINARY,'scripts/api_preflight.php','--live'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>STDERR],
        $pipes,dirname(__DIR__),$override+$env);
    $out=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $report=json_decode($out,true,64,JSON_THROW_ON_ERROR);
    if(proc_close($p)!==2||str_contains($out,'offline-fixture')||str_contains($out,str_repeat('x',32))
        ||$report['network_called']!==false||$report['authentication_verified']!==false
        ||$report['configuration']['paypal_live_webhook_config']!==(!$override&&extension_loaded('curl'))
        ||$report['paypal']['verified_prices']+count($report['paypal']['blocked_prices'])!==35)
        throw new RuntimeException('Preflight failed');
}
echo "PASS Live preflight without credentials disclosure or network calls\n";
