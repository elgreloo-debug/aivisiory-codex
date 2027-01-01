<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
ini_set('zend.exception_ignore_args','1');
use AIVisiory\Platform\{DataForSeoConnection,IntegrationReadiness};
use AIVisiory\Google\{GoogleSignIn,ProjectReports};
use AIVisiory\AI\{GroqRuntimeSecret,OfflineAIService};
use AIVisiory\Finance\{PayPalSandbox,PayPalLiveWebhook,PayPalLiveCheckout};
foreach(['Finance/PayPalSandbox','Platform/DataForSeoConnection','Platform/IntegrationReadiness',
    'Google/GoogleSignIn','Google/ProjectReports','AI/GroqRuntimeSecret','AI/OfflineAIService'] as $file)
    require_once __DIR__.'/../src/'.$file.'.php';
$read=static fn($file)=>json_decode(file_get_contents(__DIR__.'/../config/'.$file),true,64,JSON_THROW_ON_ERROR);
$report=IntegrationReadiness::report($read('services.json'),$read('service_execution_contracts_v42.json'),OfflineAIService::SUPPORTED);
$invalid=array_column(array_filter($report['services'],fn($s)=>!$s['contract_complete']),'id');
try{GoogleSignIn::config();$login=true;}catch(RuntimeException){$login=false;}
$commercial=in_array('--commercial',$argv,true);
$live=$commercial||in_array('--live',$argv,true);
$paypal=PayPalSandbox::configuration();
$providers=!$live||$commercial;
$reports=ProjectReports::client()!=='';
$reasons=['google_reports_client_id'=>$reports?'CONFIGURED_FORMAT_VALID':
    ((string)getenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID')===''?'GOOGLE_REPORTS_CLIENT_ID_MISSING':'GOOGLE_REPORTS_CLIENT_ID_INVALID_FORMAT')];
if($providers){
    // Filesystem warnings can include private paths. Fail closed and emit only stable codes.
    $diagnose=static function(callable $check,array $allowed,string $fallback):string {
        set_error_handler(static fn()=>throw new RuntimeException(),E_WARNING|E_NOTICE);
        try{
            $code=$check();
            return in_array($code,$allowed,true)?$code:$fallback;
        }catch(Throwable){
            return $fallback;
        }finally{
            restore_error_handler();
        }
    };
    $reasons['groq_format']=$diagnose(static fn()=>GroqRuntimeSecret::status()['status'],[
        'CONFIGURED_FORMAT_VALID','GROQ_SECRET_NOT_CONFIGURED','GROQ_SECRET_AMBIGUOUS',
        'GROQ_SECRET_FILE_UNSAFE','GROQ_SECRET_UNREADABLE','GROQ_SECRET_INVALID_FORMAT',
    ],'GROQ_SECRET_CHECK_FAILED');
    $reasons['dataforseo_file']=$diagnose(DataForSeoConnection::configurationStatus(...),[
        'CONFIGURED_FORMAT_VALID','DATAFORSEO_NOT_CONFIGURED','DATAFORSEO_AMBIGUOUS',
        'DATAFORSEO_FILE_UNSAFE','DATAFORSEO_INVALID_FORMAT',
    ],'DATAFORSEO_CHECK_FAILED');
}
$checks=['google_signin_config'=>$login,'google_signin_enabled'=>GoogleSignIn::available(),
    'google_reports_client_id'=>$reports,
    'groq_format'=>$providers&&$reasons['groq_format']==='CONFIGURED_FORMAT_VALID',
    'dataforseo_file'=>$providers&&$reasons['dataforseo_file']==='CONFIGURED_FORMAT_VALID',
    'paypal_sandbox_fields'=>!$paypal['missing_or_invalid'],'paypal_webhook_id'=>$paypal['webhook_id_present']];
if($live){
    require_once __DIR__.'/../src/Finance/PayPalLiveCheckout.php';
    // No DB connections or API probes. Check the worker and web processes separately.
    unset($checks['paypal_sandbox_fields'],$checks['paypal_webhook_id']);
    if($commercial){
        require_once __DIR__.'/../src/Integration/ExternalIntegrationPolicy.php';
        $checks['groq_jobs']=\AIVisiory\Integration\ExternalIntegrationPolicy::approved('groq_jobs');
    }else unset($checks['dataforseo_file'],$checks['groq_format']);
    $blocked=PayPalLiveCheckout::priceBlocks(__DIR__.'/../config/verified_fixed_prices.json');
    $checks['paypal_live_webhook_config']=PayPalLiveWebhook::configured();
    $checks['paypal_live_checkout_flag']=getenv('AIVISIORY_PAYPAL_LIVE_CHECKOUT')==='YES';
    $checks['quote_signing_secret']=strlen((string)getenv('AIVISIORY_QUOTE_SIGNING_SECRET'))>=32;
    $checks['prices_verified']=!$blocked;
    $checks['public_url']=rtrim((string)getenv('AIVISIORY_PUBLIC_URL'),'/')==='https://app.aivisiory.com/aivisiory';
    $paypal=['mode'=>'live','db_checked'=>false,'checkout_tested'=>false,'webhook_delivery_tested'=>false,
        'verified_prices'=>35-count($blocked),'blocked_prices'=>$blocked];
}
$missing=array_values(array_filter(['curl','json','openssl','mbstring','pdo_mysql'],fn($ext)=>!extension_loaded($ext)));
$broken=$report['global_issues']||$invalid||$missing||$report['service_count']!==35;
echo json_encode(['scope'=>'offline_config_only','network_called'=>false,'authentication_verified'=>false,
    'services'=>$report['service_count'],'invalid_contracts'=>$invalid,'issues'=>$report['global_issues'],
    'missing_extensions'=>$missing,'configuration'=>$checks,'configuration_reasons'=>$reasons,'paypal'=>$paypal],
    JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
exit($broken?1:(in_array(false,$checks,true)?2:0));
