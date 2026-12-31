<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
$path=tempnam(sys_get_temp_dir(),'auth-');
$key=tempnam(sys_get_temp_dir(),'key-');
try{
 file_put_contents($path,"fixture@example.org\nfixture-private\n");
 file_put_contents($key,'gsk_'.str_repeat('z',30));
 $env=['PHPRC'=>getenv('PHPRC')?:'','LD_LIBRARY_PATH'=>getenv('LD_LIBRARY_PATH')?:'',
  'AIVISIORY_ENV'=>'test','AIVISIORY_DISPOSABLE_DB'=>'YES','FIXTURE_HTTP'=>'200',
  'DATAFORSEO_CREDENTIALS_FILE'=>$path,'GROQ_API_KEY_FILE'=>$key,'PAYPAL_SANDBOX_CLIENT_ID'=>'sandbox-id',
  'PAYPAL_SANDBOX_CLIENT_SECRET'=>'fixture-private','PAYPAL_SANDBOX_MERCHANT_ID'=>'sandbox-merchant',
  'AIVISIORY_PAYPAL_SANDBOX_APPROVED'=>'YES'];
 $run=static function(array $changes,int $exit,string $mode='--authenticate',bool $analysis=false)use($env){
  $fixture=__DIR__.'/fixtures/api_auth_transport.inc';
  if(!is_file($fixture))throw new RuntimeException('Missing fixture');
  $p=proc_open([PHP_BINARY,'-d','auto_prepend_file='.$fixture,'scripts/api_auth_check.php',$mode,...($analysis?['--analysis-only']:[])],
   [['file','/dev/null','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__),$changes+$env);
  $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
  $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
  if(proc_close($p)!==$exit||preg_match('/fixture-private|sandbox-id|gsk_|fixture@example/',$out.$err))
   throw new RuntimeException('Exit status or credential handling');
  if($exit===77)return [];
  $data=json_decode($out,true,32,JSON_THROW_ON_ERROR);
  return $analysis?$data:$data['providers'];
 };
 foreach([200=>'AUTHENTICATED',401=>'AUTH_INVALID',403=>'ACCESS_DENIED',429=>'RATE_LIMITED',503=>'PROVIDER_UNAVAILABLE'] as $http=>$expected){
  $rows=$run(['FIXTURE_HTTP'=>(string)$http],$http===200?0:2);
  if(count($rows)!==3||array_unique(array_column($rows,'code'))!==[$expected])throw new RuntimeException('Incorrect HTTP classification');
 }
 foreach([28=>'CONNECTION_TIMEOUT',6=>'DNS_FAILURE',60=>'TLS_FAILURE',7=>'CONNECTION_FAILED'] as $errno=>$expected){
  $rows=$run(['FIXTURE_ERRNO'=>(string)$errno,'FIXTURE_HTTP'=>'0'],2);
  if(count($rows)!==3||$rows['groq']['code']!==$expected||array_filter(array_column($rows,'authenticated')))
   throw new RuntimeException('Transport failure accepted or misclassified');
 }
 $run(['AIVISIORY_ENV'=>'production'],77);
 foreach([$run([],0,'--check'),$run(['MALFORMED'=>'1'],2),
   $run(['GROQ_API_KEY_FILE'=>'','PAYPAL_SANDBOX_CLIENT_SECRET'=>'','DATAFORSEO_CREDENTIALS_FILE'=>''],2)] as $rows)
  if(array_filter(array_column($rows,'authenticated')))throw new RuntimeException('False authentication');
 $pair=['DATAFORSEO_LOGIN'=>'fixture@example.org','DATAFORSEO_PASSWORD'=>'fixture-private'];
 $run($pair+['DATAFORSEO_CREDENTIALS_FILE'=>''],0);
 $run($pair,2);
 $run(['DATAFORSEO_PASSWORD'=>'','DATAFORSEO_CREDENTIALS_FILE'=>'']+$pair,2);
 $run(['DATAFORSEO_CREDENTIALS_FILE'=>'','AIVISIORY_ENV'=>'production']+$pair,2,'--check');
 $isolated=$pair+['DATAFORSEO_CREDENTIALS_FILE'=>'','PAYPAL_SANDBOX_CLIENT_SECRET'=>''];
 $data=$run($isolated,0,'--authenticate',true);
 if(array_keys($data['providers'])!==['groq','dataforseo']||$data['authenticated_count']!==2
    ||$data['google']['reports_client_configured']||$data['google']['signin_enabled']
    ||isset($data['paypal_missing_or_invalid']))throw new RuntimeException('Unexpected provider scope');
 $data=$run($isolated+['AIVISIORY_GOOGLE_REPORTS_CLIENT_ID'=>'123-test.apps.googleusercontent.com'],0,'--check',true);
 if(!$data['google']['reports_client_configured']||$data['google']['signin_enabled']
    ||$data['google_consent_tested']||$data['google']['verified_grants']||$data['authenticated_count'])
    throw new RuntimeException('Google configuration is not authorization');
 $legacy=['GROQ_API_KEY_FILE'=>'','AI_API_KEY'=>file_get_contents($key)];
 $run($legacy+['AI_API_URL'=>'https://api.groq.com/openai/v1/chat/completions'],0);
 $run($legacy+['AI_API_URL'=>'https://example.org'],2);
 echo "PASS three offline auth contracts, HTTP errors, missing settings, isolation and redaction\n";
}finally{unlink($path);unlink($key);}
