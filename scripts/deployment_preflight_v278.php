<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Account/MailOutbox.php';
$checks=[];$add=static function(string $id,bool $ok,string $scope)use(&$checks):void{$checks[]=['id'=>$id,'status'=>$ok?'PASS':'BLOCKED','scope'=>$scope];};
require_once __DIR__.'/../src/MigrationIntegrity.php';
foreach(require __DIR__.'/runtime_requirements.php' as $id=>$ok){
 $add($id,$ok,$id==='php8'?'PHP CLI >= 8.1':'Actual CLI extension');
}
foreach(['DISPOSABLE_DB','GROQ_TEST_MODE','LARGE_DATASET_ENABLED'] as $flag){
 $add(strtolower($flag).'_disabled',getenv('AIVISIORY_'.$flag)!=='YES','Test mode must be disabled');
}
// A web deployment must not inherit tokens or purchase approval from the isolated CLI worker.
foreach (['DATAFORSEO_CREDENTIALS_FILE','DATAFORSEO_APPROVED_SHA256','AIVISIORY_SANDBOX_SUMMARY'] as $flag) {
    $add(strtolower($flag).'_absent', (string)getenv($flag)==='', 'Server process isolation');
}
$production=getenv('AIVISIORY_ENV')==='production';$add('production_environment',$production,'Configuration only, does not verify web server');
$rate=(string)(getenv('AIVISIORY_RATE_SECRET')?:'');$add('rate_secret',strlen($rate)>=32,'Presence/length only; value is never printed');
foreach(['MAIL','PLATFORM'] as $purpose){$key=(string)(getenv('AIVISIORY_'.$purpose.'_ENCRYPTION_KEY')?:'');$add(strtolower($purpose).'_encryption_key',preg_match('/^[a-f0-9]{64}$/iD',$key)===1,'Expected64hex secret; value is never printed');}
try{\AIVisiory\Account\MailOutbox::assertConfigured();$add('account_mail_configuration',true,'Encryption/base URL only; delivery not tested');}catch(Throwable $e){$add('account_mail_configuration',false,'Encryption/base URL missing or invalid; secrets omitted');}
$add('local_mail_export_disabled',getenv('AIVISIORY_ALLOW_LOCAL_MAIL')!=='YES','Production configuration');
$url=(string)(getenv('AIVISIORY_PUBLIC_URL')?:'');$parts=parse_url($url);$add('https_public_url',is_array($parts)&&($parts['scheme']??null)==='https'&&($parts['path']??'')==='/aivisiory'&&!isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['query'])&&!isset($parts['fragment']),'Configured URL only, not DNS/TLS verification');
require_once __DIR__.'/../src/Google/GoogleSignIn.php';
require_once __DIR__.'/../src/Integration/ExternalIntegrationPolicy.php';
if(getenv('AIVISIORY_GOOGLE_SIGNIN_APPROVED')==='YES'){
 $add('google_signin_configuration',\AIVisiory\Google\GoogleSignIn::available(),'Check login callback against the public HTTPS application URL');
}
$jobs=\AIVisiory\Integration\ExternalIntegrationPolicy::approved('groq_jobs');
if(getenv('AIVISIORY_GROQ_JOBS_APPROVED')==='YES'||getenv('AIVISIORY_GROQ_PRODUCTION_DISPATCH')==='ENABLED'||getenv('AIVISIORY_GROQ_CUSTOMER_BILLING')==='ENABLED'){
 $add('groq_jobs_authorization',$jobs,'Requires explicit jobs, dispatch and billing approval together');
}
$add('groq_demo_disabled',getenv('AIVISIORY_GROQ_DEMO_BUDGET_MICRO_USD')===false,'No demo allowance in web process');
if(in_array('--pilot',$argv,true)){
 require_once __DIR__.'/../src/ServiceWorkbench/PilotLimits.php';
 try{$enabled=\AIVisiory\ServiceWorkbench\PilotLimits::enabled();}
 catch(RuntimeException $e){$enabled=false;}
 $add('pilot_limits',$enabled,'Opt-in source size and row limits for pilot imports');
 $seconds=getenv('AIVISIORY_HTTP_DEADLINE_SECONDS');
 if($seconds===false||$seconds==='')$seconds='30';
 $add('pilot_http_deadline',getenv('AIVISIORY_HTTP_DEADLINE_ENABLED')==='YES'
  &&preg_match('/^[1-9][0-9]?$/D',$seconds)&&(int)$seconds>=2&&(int)$seconds<=60,
  'Pilot configuration only. Verify watchdog operation on the target web server.');
}
if(in_array('--database',$argv,true)){
 $connected=false;
 try{$db=\AIVisiory\Infrastructure\Db::connect();$version=(string)$db->query('SELECT VERSION()')->fetchColumn();$connected=true;$add('database_connection',true,stripos($version,'mariadb')!==false?'Actual MariaDB connection; target MySQL remains separate':'Actual MySQL connection');
  $files=glob(__DIR__.'/../sql/[0-9][0-9][0-9]_*.sql')?:[];
  $state=\AIVisiory\Infrastructure\MigrationIntegrity::inspect($db,$files);
  $complete=$files!==[]&&!$state['unknown']&&$state['applied']===count($files);
  $add('migration_names',$complete,'Every migration must be recorded');
  $add('migration_hashes',$complete&&$state['initialized']&&!$state['missing']&&!$state['changed'],
   'Recorded source hashes only. Live DDL and backup restoration require separate checks.');
  $account=(string)$db->query('SELECT CURRENT_USER()')->fetchColumn();$add('least_privilege_database_user',!$production||!str_starts_with(strtolower($account),'root@'),'Dedicated runtime account; permission review still required');
 }catch(Throwable $e){$add($connected?'database_inspection':'database_connection',false,'Connection/schema unavailable; DSN and errors are never printed');}
}else $checks[]=['id'=>'database_connection','status'=>'SKIP','scope'=>'Pass --database for actual read-only connection checks'];
$blockers=count(array_filter($checks,static fn($c)=>$c['status']==='BLOCKED'));
echo json_encode(['version'=>'deployment-preflight-v278','generated_at'=>gmdate('c'),'decision'=>$blockers?'ENVIRONMENT_BLOCKED':'CONFIGURATION_CHECKS_PASSED','production_ready'=>false,'scope'=>'Read-only CLI environment checks; product acceptance, web SAPI, browser, provider, finance, backup and restore are not certified','checks'=>$checks],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
exit($blockers?2:0);
