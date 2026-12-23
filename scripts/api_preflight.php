<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
ini_set('zend.exception_ignore_args','1');
use AIVisiory\Platform\{DataForSeoConnection,IntegrationReadiness};
use AIVisiory\Google\{GoogleSignIn,ProjectReports};
use AIVisiory\AI\{GroqRuntimeSecret,OfflineAIService};
use AIVisiory\Finance\PayPalSandbox;
foreach(['Finance/PayPalSandbox','Platform/DataForSeoConnection','Platform/IntegrationReadiness',
    'Google/GoogleSignIn','Google/ProjectReports','AI/GroqRuntimeSecret','AI/OfflineAIService'] as $file)
    require_once __DIR__.'/../src/'.$file.'.php';
$read=static fn($file)=>json_decode(file_get_contents(__DIR__.'/../config/'.$file),true,64,JSON_THROW_ON_ERROR);
$report=IntegrationReadiness::report($read('services.json'),$read('service_execution_contracts_v42.json'),OfflineAIService::SUPPORTED);
$invalid=array_column(array_filter($report['services'],fn($s)=>!$s['contract_complete']),'id');
try{GoogleSignIn::config();$login=true;}catch(RuntimeException){$login=false;}
$paypal=PayPalSandbox::configuration();
$groq=GroqRuntimeSecret::status();
$checks=['google_signin_config'=>$login,'google_signin_enabled'=>GoogleSignIn::available(),
    'google_reports_client_id'=>ProjectReports::client()!=='',
    'groq_format'=>$groq['status']==='CONFIGURED_FORMAT_VALID',
    'dataforseo_file'=>DataForSeoConnection::credentialsConfigured(),
    'paypal_sandbox_fields'=>!$paypal['missing_or_invalid'],'paypal_webhook_id'=>$paypal['webhook_id_present']];
$missing=array_values(array_filter(['curl','json','openssl','mbstring','pdo_mysql'],fn($ext)=>!extension_loaded($ext)));
$broken=$report['global_issues']||$invalid||$missing||$report['service_count']!==35;
echo json_encode(['scope'=>'offline_config_only','network_called'=>false,'authentication_verified'=>false,
    'services'=>$report['service_count'],'invalid_contracts'=>$invalid,'issues'=>$report['global_issues'],
    'missing_extensions'=>$missing,'configuration'=>$checks,'paypal'=>$paypal],
    JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
exit($broken?1:(in_array(false,$checks,true)?2:0));
