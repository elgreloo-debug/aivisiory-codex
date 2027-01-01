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
function preflight72(array $vars,int $expected,string $flag='',bool $restrictPaths=false):array{
    $ini=$restrictPaths?['-d','open_basedir='.dirname(__DIR__)]:[];
    $p=proc_open([PHP_BINARY,...$ini,__DIR__.'/../scripts/api_preflight.php',...($flag===''?[]:[$flag])],
        [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$vars+['AIVISIORY_ENV'=>'test']+
        array_intersect_key(getenv(),array_flip(['PATH','LD_LIBRARY_PATH','PHPRC','PHP_INI_SCAN_DIR'])));
    $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
    verifyApi(proc_close($p)===$expected&&$err===''&&!preg_match('/FakeOnly|test@example|123-fake|api-check-|gsk_/',$out));
    $result=json_decode($out,true,32,JSON_THROW_ON_ERROR);
    verifyApi($result['scope']==='offline_config_only'&&!$result['network_called']&&!$result['authentication_verified']);
    if($flag==='')verifyApi(!$result['paypal']['live_enabled']);
    foreach($result['configuration_reasons'] as $check=>$code){
        verifyApi($result['configuration'][$check]===($code==='CONFIGURED_FORMAT_VALID'));
    }
    return $result;
}
$missing=preflight72([],2);
verifyApi(!array_filter($missing['configuration']));
verifyApi($missing['configuration_reasons']===['google_reports_client_id'=>'GOOGLE_REPORTS_CLIENT_ID_MISSING',
    'groq_format'=>'GROQ_SECRET_NOT_CONFIGURED','dataforseo_file'=>'DATAFORSEO_NOT_CONFIGURED']);
verifyApi(preflight72([],2,'--commercial')['configuration_reasons']===$missing['configuration_reasons']);
verifyApi(preflight72([],2,'--live')['configuration_reasons']===['google_reports_client_id'=>'GOOGLE_REPORTS_CLIENT_ID_MISSING']);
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
    $valid=preflight72($env,0);
    verifyApi(!in_array(false,$valid['configuration'],true));
    verifyApi($valid['configuration_reasons']===array_fill_keys(array_keys($missing['configuration_reasons']),'CONFIGURED_FORMAT_VALID'));
    $pair=['AIVISIORY_DISPOSABLE_DB'=>'YES','DATAFORSEO_LOGIN'=>'test@example.invalid','DATAFORSEO_PASSWORD'=>'FakeOnly'];
    $ambiguous=preflight72(['GROQ_API_KEY_FILE'=>$file]+$pair+$env,2)['configuration_reasons'];
    verifyApi($ambiguous['dataforseo_file']==='DATAFORSEO_AMBIGUOUS'&&$ambiguous['groq_format']==='GROQ_SECRET_AMBIGUOUS');
    verifyApi(preflight72(['DATAFORSEO_CREDENTIALS_FILE'=>'']+$pair+$env,0)['configuration_reasons']===$valid['configuration_reasons']);
    verifyApi(preflight72(['DATAFORSEO_CREDENTIALS_FILE'=>'','DATAFORSEO_LOGIN'=>'FakeOnly']+$pair+$env,2)
        ['configuration_reasons']['dataforseo_file']==='DATAFORSEO_INVALID_FORMAT');
    file_put_contents($file,"FakeOnly\n");
    $malformed=preflight72(['GROQ_API_KEY'=>'FakeOnly','AIVISIORY_GOOGLE_REPORTS_CLIENT_ID'=>'FakeOnly']+$env,2);
    verifyApi($malformed['configuration_reasons']===['google_reports_client_id'=>'GOOGLE_REPORTS_CLIENT_ID_INVALID_FORMAT',
        'groq_format'=>'GROQ_SECRET_INVALID_FORMAT','dataforseo_file'=>'DATAFORSEO_INVALID_FORMAT']);
    chmod($file,0644);
    $unsafe=preflight72(['GROQ_API_KEY'=>'','GROQ_API_KEY_FILE'=>$file]+$env,2)['configuration_reasons'];
    verifyApi($unsafe['dataforseo_file']==='DATAFORSEO_FILE_UNSAFE'&&$unsafe['groq_format']==='GROQ_SECRET_FILE_UNSAFE');
    $relative=preflight72(['GROQ_API_KEY'=>'','GROQ_API_KEY_FILE'=>'FakeOnly','DATAFORSEO_CREDENTIALS_FILE'=>'FakeOnly']+$env,2);
    verifyApi($relative['configuration_reasons']===$unsafe);
    // Trigger actual open_basedir warnings and require both streams to stay free of paths.
    $denied=preflight72(['GROQ_API_KEY'=>'','GROQ_API_KEY_FILE'=>'/FakeOnly','DATAFORSEO_CREDENTIALS_FILE'=>'/FakeOnly']+$env,2,'',true);
    verifyApi($denied['configuration_reasons']['groq_format']==='GROQ_SECRET_CHECK_FAILED'
        &&$denied['configuration_reasons']['dataforseo_file']==='DATAFORSEO_CHECK_FAILED');
}finally{unlink($file);}
echo "PASS offline providers, missing, malformed, ambiguous and unsafe settings, redaction, PayPal amounts and 28 HTTP failures\n";
