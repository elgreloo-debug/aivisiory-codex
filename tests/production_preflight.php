<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
$env=['AIVISIORY_ENV'=>'production','AIVISIORY_PUBLIC_URL'=>'https://example.org/aivisiory'];
$env+=array_intersect_key(getenv(),array_flip(["LD_LIBRARY_PATH","PHPRC","PHP_INI_SCAN_DIR"]));
foreach(['RATE_SECRET','MAIL_ENCRYPTION_KEY','PLATFORM_ENCRYPTION_KEY'] as $key)$env['AIVISIORY_'.$key]=bin2hex(random_bytes(32));
$probe=static function(array $overrides,?string $blocked,bool $pilot=false)use($env){
 $command=[PHP_BINARY,__DIR__.'/../scripts/deployment_preflight_v278.php'];
 if($pilot)$command[]='--pilot';
 $proc=proc_open($command,[1=>['pipe','w'],2=>['redirect',1]],$pipes,null,$overrides+$env);
 $output=stream_get_contents($pipes[1]);fclose($pipes[1]);
 if(proc_close($proc)!==($blocked===null?0:2))throw new RuntimeException('exit status '.$blocked);
 foreach($overrides+$env as $value)if(strlen($value)===64&&str_contains($output,$value))throw new RuntimeException('secret disclosure');
 $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);
 $checks=array_column($result['checks'],'status','id');
 if($result['production_ready']!==false||$checks['database_connection']!=='SKIP'||($blocked!==null&&$checks[$blocked]!=='BLOCKED'))throw new RuntimeException('incorrect gate '.$blocked);
};
$probe([],null);
foreach (['DATAFORSEO_CREDENTIALS_FILE','DATAFORSEO_APPROVED_SHA256','AIVISIORY_SANDBOX_SUMMARY'] as $flag) {
    $probe([$flag=>bin2hex(random_bytes(32))],strtolower($flag).'_absent');
}
foreach(['DISPOSABLE_DB','GROQ_TEST_MODE','LARGE_DATASET_ENABLED'] as $flag)$probe(['AIVISIORY_'.$flag=>'YES'],strtolower($flag).'_disabled');
$probe(['AIVISIORY_GOOGLE_SIGNIN_APPROVED'=>'YES'],'google_signin_configuration');
$probe(['AIVISIORY_GROQ_PRODUCTION_DISPATCH'=>'ENABLED'],'groq_jobs_authorization');
$probe(['AIVISIORY_GROQ_DEMO_BUDGET_MICRO_USD'=>'10000'],'groq_demo_disabled');
$probe(['AIVISIORY_ALLOW_LOCAL_MAIL'=>'YES'],'local_mail_export_disabled');
$probe(['AIVISIORY_PUBLIC_URL'=>'http://example.org/aivisiory'],'https_public_url');
$probe(['AIVISIORY_RATE_SECRET'=>''],'rate_secret');
$pilot=['AIVISIORY_PILOT_LIMITS'=>'YES','AIVISIORY_HTTP_DEADLINE_ENABLED'=>'YES'];
$probe($pilot,null,true);
$probe(['AIVISIORY_HTTP_DEADLINE_SECONDS'=>'60']+$pilot,null,true);
$probe(['AIVISIORY_PILOT_LIMITS'=>'NO']+$pilot,'pilot_limits',true);
$probe(['AIVISIORY_HTTP_DEADLINE_ENABLED'=>'NO']+$pilot,'pilot_http_deadline',true);
foreach(['1','61','invalid'] as $time)$probe(['AIVISIORY_HTTP_DEADLINE_SECONDS'=>$time]+$pilot,'pilot_http_deadline',true);
echo "PASS pilot limits, deadline, configuration only, test switches, HTTPS, rate secret and redaction\n";
