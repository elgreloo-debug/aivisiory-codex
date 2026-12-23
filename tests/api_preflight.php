<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/PayPalSandbox.php';
use AIVisiory\Finance\{PayPalOfflineContract,PayPalSandbox};
use AIVisiory\Platform\ProviderResponseNormalizer;
function verifyApi(bool $ok):void{if(!$ok)throw new RuntimeException('Failed check at '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);}
foreach([1000,1037,100000000] as $amount){
    $demo=PayPalOfflineContract::mockCheckout(42,$amount);
    verifyApi($demo['capture_receipt']['amount_cents']===$amount&&!$demo['billing_eligible']&&!$demo['wallet_changed']&&!$demo['money_moved']);
}
foreach(['paypal'=>['{"access_token":""}','{"access_token":false}','{"access_token":"bad token"}','{"access_token":"test","expires_in":0}','{"access_token":"test","token_type":"basic"}'],
    'groq'=>['{"choices":[],"usage":{}}','{"choices":[false],"usage":{}}'],
    'anthropic'=>['{"content":[{}],"usage":null}']] as $provider=>$bad)
foreach($bad as $body){
    try{ProviderResponseNormalizer::normalize($provider,200,$body);throw new RuntimeException("Accepted malformed $provider");}
    catch(UnexpectedValueException){}
}
foreach(['paypal','google_gsc','google_ga4','groq','anthropic','pagespeed','dataforseo'] as $provider){
    foreach([401,403,429,503] as $status){
        $error=ProviderResponseNormalizer::normalize($provider,$status,'{"error":"test"}',false);
        verifyApi(!$error['ok']&&!$error['retryable']);
    }
}
function preflight72(array $vars,int $expected):array{
    $p=proc_open([PHP_BINARY,__DIR__.'/../scripts/api_preflight.php'],[1=>['pipe','w']],$pipes,null,$vars+
        array_intersect_key(getenv(),array_flip(['PATH','LD_LIBRARY_PATH','PHPRC','PHP_INI_SCAN_DIR'])));
    $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    verifyApi(proc_close($p)===$expected&&!str_contains($out,'FakeOnly'));
    $result=json_decode($out,true,32,JSON_THROW_ON_ERROR);
    verifyApi(!$result['network_called']&&!$result['authentication_verified']&&!$result['paypal']['live_enabled']);
    return $result;
}
verifyApi(!array_filter(preflight72([],2)['configuration']));
$file=tempnam(sys_get_temp_dir(),'api-check-');
try{
    file_put_contents($file,"test@example.invalid\nFakeOnly\n");
    $env=['AIVISIORY_ENV'=>'test','AIVISIORY_GOOGLE_CLIENT_ID'=>'123-fake.apps.googleusercontent.com',
        'AIVISIORY_GOOGLE_CLIENT_SECRET'=>'FakeOnly','AIVISIORY_GOOGLE_SIGNIN_APPROVED'=>'YES',
        'AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI'=>'https://test.invalid/aivisiory/oauth/google/login-callback',
        'AIVISIORY_GOOGLE_REPORTS_CLIENT_ID'=>'123-fake.apps.googleusercontent.com',
        'GROQ_API_KEY'=>'gsk_'.str_repeat('FakeOnly',5),'DATAFORSEO_CREDENTIALS_FILE'=>$file,
        'PAYPAL_SANDBOX_CLIENT_ID'=>'FakeOnly','PAYPAL_SANDBOX_CLIENT_SECRET'=>'FakeOnly',
        'PAYPAL_SANDBOX_MERCHANT_ID'=>'FakeOnly','PAYPAL_SANDBOX_WEBHOOK_ID'=>'FakeOnly'];
    verifyApi(!in_array(false,preflight72($env,0)['configuration'],true));
    chmod($file,0644);
    verifyApi(!preflight72($env,2)['configuration']['dataforseo_file']);
}finally{unlink($file);}
echo "PASS offline providers, missing and dummy settings, redaction, PayPal amounts and 28 HTTP failures\n";
