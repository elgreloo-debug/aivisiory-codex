<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
$env=['AIVISIORY_ENV'=>'production','AIVISIORY_PUBLIC_URL'=>'https://example.org/aivisiory'];
$env+=array_intersect_key(getenv(),array_flip(["LD_LIBRARY_PATH","PHPRC","PHP_INI_SCAN_DIR"]));
foreach(['RATE_SECRET','MAIL_ENCRYPTION_KEY','PLATFORM_ENCRYPTION_KEY'] as $key)$env['AIVISIORY_'.$key]=bin2hex(random_bytes(32));
$probe=static function(array $overrides,?string $blocked)use($env){
 $proc=proc_open([PHP_BINARY,__DIR__.'/../scripts/deployment_preflight_v278.php'],[1=>['pipe','w'],2=>['redirect',1]],$pipes,null,$overrides+$env);
 $output=stream_get_contents($pipes[1]);fclose($pipes[1]);
 if(proc_close($proc)!==($blocked===null?0:2))throw new RuntimeException('exit status '.$blocked);
 foreach($env as $value)if(strlen($value)===64&&str_contains($output,$value))throw new RuntimeException('secret disclosure');
 $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);
 $checks=array_column($result['checks'],'status','id');
 if($result['production_ready']!==false||$checks['database_connection']!=='SKIP'||($blocked!==null&&$checks[$blocked]!=='BLOCKED'))throw new RuntimeException('incorrect gate '.$blocked);
};
$probe([],null);
foreach(['DISPOSABLE_DB','GROQ_TEST_MODE','LARGE_DATASET_ENABLED'] as $flag)$probe(['AIVISIORY_'.$flag=>'YES'],strtolower($flag).'_disabled');
$probe(['AIVISIORY_ALLOW_LOCAL_MAIL'=>'YES'],'local_mail_export_disabled');
$probe(['AIVISIORY_PUBLIC_URL'=>'http://example.org/aivisiory'],'https_public_url');
$probe(['AIVISIORY_RATE_SECRET'=>''],'rate_secret');
echo "PASS configuration only, test switches, HTTPS, rate secret and redaction\n";
