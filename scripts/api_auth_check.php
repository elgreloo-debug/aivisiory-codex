<?php
declare(strict_types=1);
use AIVisiory\AI\GroqRuntimeSecret;
use AIVisiory\Platform\{ProviderLiveProbe,ProviderConnectionResult,DataForSeoConnection};
use AIVisiory\Finance\PayPalSandbox;
if(PHP_SAPI!=='cli')exit(77);
ini_set('zend.exception_ignore_args','1');
ini_set('display_errors','0');
foreach(['AI/GroqRuntimeSecret','Platform/ProviderProfiles','Platform/ProviderConnectionResult',
 'Platform/ProviderLiveProbe','Platform/DataForSeoConnection','Finance/PayPalSandbox'] as $file)
 require_once __DIR__.'/../src/'.$file.'.php';

if($argc!==2||!in_array($argv[1],['--check','--authenticate'],true)){
 fwrite(STDERR,"Usage: php scripts/api_auth_check.php --check | --authenticate\n");exit(64);
}
$send=$argv[1]==='--authenticate';
if($send&&(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')){
 fwrite(STDERR,"ISOLATED_TEST_REQUIRED\n");exit(77);
}
$groq=GroqRuntimeSecret::status();
$paypal=PayPalSandbox::configuration();
$ready=[
 'groq'=>$groq['status']==='CONFIGURED_FORMAT_VALID'?null:$groq['status'],
 'dataforseo'=>DataForSeoConnection::credentialsConfigured()?null:'PRIVATE_CREDENTIALS_REQUIRED',
 'paypal_sandbox'=>$paypal['missing_or_invalid']?'PAYPAL_CONFIG_REQUIRED':(!$paypal['sandbox_approved']?'SANDBOX_DISABLED':null),
];
$rows=[];
foreach($ready as $id=>$block){
 $code=$block??'NOT_TESTED';
 if($send&&$block===null){
  if(!extension_loaded('curl'))$code='CURL_UNAVAILABLE';
  else try{
   if($id==='groq'){
    $code=ProviderLiveProbe::run('groq',['api_key'=>GroqRuntimeSecret::load()])['code'];
   }elseif($id==='dataforseo'){
    $code=DataForSeoConnection::fetch('account')['connected']===true?'AUTHENTICATED':'UNEXPECTED_RESPONSE';
   }else{
    // Exchange sandbox credentials only. Never call createOrder or capture.
    PayPalSandbox::connect(1,1000);
    $code='AUTHENTICATED';
   }
  }catch(Throwable $e){
   $message=$e->getMessage();
   $http=$message==='PAYPAL_AUTH_FAILED'?$e->getCode():0;
   if(preg_match('/^HTTP_([1-5][0-9]{2})$/D',$message,$m))$http=(int)$m[1];
   if($http>=100&&$http<=599)$code=ProviderConnectionResult::fromHttp($id==='paypal_sandbox'?'paypal':$id,$http)['code'];
   else $code=match($message){
    'TRANSPORT_ERROR','PAYPAL_TRANSPORT_UNCERTAIN'=>'TRANSPORT_ERROR',
    'ACCOUNT_MISMATCH','INVALID_COST','PROVIDER_ERROR','INVALID_TASKS','EMPTY_RESULT','PAYPAL_AUTH_INVALID'=>$message,
    default=>'AUTH_NOT_VERIFIED',
   };
  }
 }
 $rows[$id]=['configured'=>$block===null,'code'=>$code,'authenticated'=>$code==='AUTHENTICATED'];
}
$authenticated=count(array_filter(array_column($rows,'authenticated')));
echo json_encode(['scope'=>'operator_auth_only','providers'=>$rows,'authenticated_count'=>$authenticated,
 'paypal_missing_or_invalid'=>$paypal['missing_or_invalid'],'webhook_tested'=>false,'google_consent_tested'=>false,
 'model_generation_requested'=>false,'payments_requested'=>false,'commercial_acceptance'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
exit($send?($authenticated===count($rows)?0:2):(array_filter($ready)?2:0));
