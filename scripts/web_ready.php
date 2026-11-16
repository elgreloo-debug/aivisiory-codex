<?php
declare(strict_types=1);
/** Local CLI readiness: DB plus actual Apache-side PHP session persistence, not login credentials. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$curl=null;$oldErrors=null;$exitCode=0;
try{
 if(!extension_loaded('curl')||!class_exists(DOMDocument::class)||!function_exists('libxml_use_internal_errors'))throw new RuntimeException('RUNTIME_NOT_READY');
 require_once __DIR__.'/../src/Operations/WebTemporaryStorageHealth.php';
 if(AIVisiory\Operations\WebTemporaryStorageHealth::inspect()['requires_attention'])throw new RuntimeException('TEMPORARY_STORAGE_NOT_READY');
 $oldErrors=libxml_use_internal_errors(true);require_once __DIR__.'/../src/Db.php';
 AIVisiory\Infrastructure\Db::connect()->query('SELECT 1')->fetchColumn();
 $curl=curl_init('http://127.0.0.1/aivisiory/login?lang=en');if($curl===false)throw new RuntimeException('HTTP_NOT_READY');
 curl_setopt_array($curl,[CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>2,CURLOPT_COOKIEFILE=>'']);
 $first=null;
 for($i=0;$i<2;$i++){
  $body='';
  curl_setopt($curl,CURLOPT_WRITEFUNCTION,static function(CurlHandle $handle,string $chunk)use(&$body):int{if(strlen($body)+strlen($chunk)>65536)return 0;$body.=$chunk;return strlen($chunk);});
  if(curl_exec($curl)!==true||curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200)throw new RuntimeException('HTTP_NOT_READY');
  $dom=new DOMDocument();if(!$dom->loadHTML($body,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))throw new RuntimeException('FORM_NOT_READY');
  $token=(new DOMXPath($dom))->evaluate('string(//input[@name="csrf"]/@value)');
  if(!is_string($token)||preg_match('/^[a-f0-9]{64}$/D',$token)!==1)throw new RuntimeException('SESSION_NOT_READY');
  if($first!==null&&!hash_equals($first,$token))throw new RuntimeException('SESSION_NOT_PERSISTENT');
  $first=$token;
 }
 echo "WEB_READY\n";
}catch(Throwable $e){fwrite(STDERR,"WEB_NOT_READY\n");$exitCode=1;}
finally{if($curl instanceof CurlHandle)curl_close($curl);if($oldErrors!==null){libxml_clear_errors();libxml_use_internal_errors($oldErrors);}}
exit($exitCode);
