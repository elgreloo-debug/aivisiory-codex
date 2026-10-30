<?php
declare(strict_types=1);
$src=file_get_contents(__DIR__.'/../src/Crawl/SafeHttpTransport.php');
$need=["CURLOPT_PROXY=>''","CURLOPT_NOPROXY=>'*'","CURLOPT_RESOLVE=>","CURLOPT_FOLLOWLOCATION=>false","SafeUrlPolicy::verifyAddresses(","CURLOPT_SSL_VERIFYPEER=>true","CURLOPT_SSL_VERIFYHOST=>2"];
foreach($need as $token){if(strpos($src,$token)===false){fwrite(STDERR,"FAIL missing fetch guard: $token\n");exit(1);}}
$apply=strpos($src,'curl_setopt_array(');$proxy=strpos($src,"CURLOPT_PROXY=>''");$close=strpos($src,']);',$apply===false?0:$apply);
if($apply===false||$proxy===false||$close===false||$proxy<$apply||$proxy>$close){fwrite(STDERR,"FAIL proxy guard is not applied to transport\n");exit(1);}
require_once __DIR__.'/../src/SafeUrlPolicy.php';
use AIVisiory\Security\SafeUrlPolicy;
foreach(['https://example.com','http://example.org/path'] as $url){if(SafeUrlPolicy::parse($url)['url']!==$url)exit(1);}
foreach(['http://127.0.0.1','http://localhost','http://user:pass@example.com','http://example.com:8080'] as $url){try{SafeUrlPolicy::parse($url);fwrite(STDERR,"FAIL admitted $url\n");exit(1);}catch(InvalidArgumentException $expected){}}
foreach(['127.0.0.1','10.1.1.1','169.254.169.254','192.168.1.2'] as $ip){if(SafeUrlPolicy::publicIp($ip)){fwrite(STDERR,"FAIL admitted $ip\n");exit(1);}}
echo "PARTIAL: proxy bypass prevention, pinned DNS, TLS, redirects, URL and private IP guards verified statically; live cURL skipped offline\n";
